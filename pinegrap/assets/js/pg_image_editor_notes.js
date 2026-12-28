/**
 * Pinegrap - Enterprise Website Platform
 *
 * Image editor: the notes a person pins on the canvas for the assistant.
 * While the Assistant tab shows, a small bar at the stage's bottom offers
 * "Pin a note" (a press sets a numbered mark), "Mark an area" (a drag draws
 * a dashed frame) and "Note on selection" (the layers chosen). A new mark
 * opens a box for its words; Enter confirms, Escape takes a mark with no
 * words away. The notes stand as chips above the talk's writing box and go
 * with the next line in the canvas's outline (M.assistOutline(), checked
 * again in includes/workspace/assistant_talk_canvas_notes.php), their
 * numbers drawn on the picture beside it (notePicture()); once the line is
 * sent they leave the canvas, and the sent line shows them: a press on one
 * shows its mark faded where it stood, until the next press elsewhere,
 * Escape or the talk's next line.
 *
 * A note is never part of the design: it lives beside the document, not in
 * it, so no undo step, version, save, export or thumbnail holds one. A note
 * knows its scene and its layers by the marks of the Assistant tab's part
 * (assistMarks()), as their ids are given again after a deletion. Notes not
 * sent yet are kept in the browser's session storage, for the person and
 * the saved file; a canvas never saved has no name to keep them under.
 *
 * From the keyboard a button of the bar sets its mark in the middle of what
 * shows, and the arrow keys on a mark move it (Shift by 10, Alt sizes an
 * area). With two fingers, Space or the wheel the view moves as ever.
 *
 * A part of window.PgImageEditor, bundled after the Assistant tab's part,
 * whose methods it wraps; it hangs its code on the editor through
 * PgImageEditor.parts (docs/memory/ui/image-editor-parts.md).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2026 Erdal Güral. All rights reserved.
 * @license     Proprietary, see license-editors.txt
 */

(function (X) {
    'use strict';

    var Editor = X.Editor, M = X.M, t = X.t, el = X.el, config = X.config, proto = Editor.prototype;

    // As the server takes them (assistant_talk_canvas_notes.php): the notes
    // of a line, a note's characters and its highest number.
    var MOST = 20, TEXT_MAX = 500, NUMBER_MAX = 999;

    var KEPT = 'pgie.notes.';

    // A phone held upright, where the talk stands under the stage.
    var PHONE = '(max-width: 599.98px)';

    // ---- without the page: the notes' numbers, words and places ----

    // Words on one line, a character no line can hold left out.
    function text(raw) {
        return String((typeof raw === 'string') ? raw : '').replace(/\s+/g, ' ').replace(/[\u0000-\u001f\u007f-\u009f]/g, '').trim();
    }

    // Characters as the server counts them: an emoji is one, not two.
    function length(words) {
        return Array.from(words).length;
    }

    // Whether there is a letter or a sign to read (not only zero-width
    // marks and blanks).
    function said(words) {
        return new RegExp('[^\\p{Z}\\p{C}]', 'u').test(words);
    }

    // The canvas in whole pixels, as the outline names its size.
    function board(box) {
        return { x: Math.round(box.x), y: Math.round(box.y), w: Math.max(1, Math.round(box.w)), h: Math.max(1, Math.round(box.h)) };
    }

    // A point [x, y] on the canvas b, its edge included.
    function point(p, b) {
        return [M.clamp(Math.round(p[0]), b.x, b.x + b.w), M.clamp(Math.round(p[1]), b.y, b.y + b.h)];
    }

    // The area between two points, cut to the canvas; null when nothing of
    // it lies on the canvas.
    function area(p, q, b) {
        var from = point([Math.min(p[0], q[0]), Math.min(p[1], q[1])], b), to = point([Math.max(p[0], q[0]), Math.max(p[1], q[1])], b);

        return ((to[0] > from[0]) && (to[1] > from[1])) ? [from[0], from[1], to[0] - from[0], to[1] - from[1]] : null;
    }

    // A place { at } or { box } moved by dx, dy and kept on the canvas; an
    // area keeps its size.
    function moved(place, dx, dy, b) {
        var a = place.box;

        if (!a) {
            return { at: point([place.at[0] + dx, place.at[1] + dy], b) };
        }

        return { box: [
            M.clamp(Math.round(a[0] + dx), b.x, Math.max(b.x, b.x + b.w - a[2])),
            M.clamp(Math.round(a[1] + dy), b.y, Math.max(b.y, b.y + b.h - a[3])), a[2], a[3]
        ] };
    }

    // An area made wider and taller by dw, dh, on the canvas.
    function sized(a, dw, dh, b) {
        return [a[0], a[1], M.clamp(a[2] + dw, 1, Math.max(1, b.x + b.w - a[0])), M.clamp(a[3] + dh, 1, Math.max(1, b.y + b.h - a[1]))];
    }

    // The number of a new note: one after the last given, so a removed
    // note's is not used again; 1 once none is left.
    function next(notes, last) {
        var n = notes.length ? last + 1 : 1;

        if (n > NUMBER_MAX) {
            for (n = 1; notes.some(function (note) { return note.n === n; }); n++) {
                // The first number free.
            }
        }

        return n;
    }

    // Why a note cannot go with a line now, as the server would refuse it:
    // '' when it can. f: gone (its scene), open (its scene is the open
    // one), twin (another scene has its name), layers (its layers still
    // there), over (more layers than an outline names), board.
    function refusal(note, f) {
        var a = note.box || (note.at ? note.at.concat(0, 0) : null);

        if (!said(note.text)) {
            return 'notesBlank';
        }

        if (length(note.text) > TEXT_MAX) {
            return 'notesLong';
        }

        if (f.gone) {
            return 'notesNoScene';
        }

        if (note.layers && !f.open) {
            return 'notesClosed';
        }

        if (note.layers && (!f.layers.length || f.over)) {
            return 'notesNoLayer';
        }

        if (!f.open && f.twin) {
            return 'notesTwin';
        }

        return (a && ((a[0] < f.board.x) || (a[1] < f.board.y) || (a[0] + a[2] > f.board.x + f.board.w) || (a[1] + a[3] > f.board.y + f.board.h))) ? 'notesOutside' : '';
    }

    // Where the note box stands: beside its mark, right before left; over
    // or under it where neither side has room. mark { x, y }, size and room
    // { w, h } in the stage's pixels.
    function boxPlace(mark, size, room) {
        var gap = 22, edge = 8, x = mark.x + gap, y = mark.y - gap;

        if (x + size.w > room.w - edge) {
            x = mark.x - gap - size.w;
        }

        if (x < edge) {
            x = mark.x - size.w / 2;
            y = (mark.y + gap + size.h <= room.h - edge) ? mark.y + gap : mark.y - gap - size.h;
        }

        return { x: Math.round(Math.max(edge, Math.min(x, room.w - size.w - edge))), y: Math.round(Math.max(edge, Math.min(y, room.h - size.h - edge))) };
    }

    // Where the bar stands over what covers the stage's bottom: 10 px above
    // it, or low, its labels alone, where the free part of the stage is not
    // as tall as the bar (52 px): a phone's talk with the scenes unfolded.
    function barPlace(height, covered) {
        var low = height - covered < 66;

        return { low: low, bottom: covered + (low ? 2 : 10) };
    }

    // A place [x, y] or [x, y, w, h] of the canvas in the pixels of its
    // picture: box is the part of the canvas drawn (M.saveBox()), size the
    // picture's (M.assistPictureSize()).
    function pictured(place, box, size) {
        var kx = size.w / Math.max(1, box.w), ky = size.h / Math.max(1, box.h);

        return { x: (place[0] - (box.x || 0)) * kx, y: (place[1] - (box.y || 0)) * ky, w: (place[2] || 0) * kx, h: (place[3] || 0) * ky };
    }

    // Where the notes' numbers stand in the picture, all in its pixels: rows
    // [{ n, place (pictured()), point }] in, out for each row that shows in
    // it { n, dot { x, y } or null, frame { x, y, w, h } or null, badge
    // { x, y, w, h } with x, y its middle, line [x, y] where the badge
    // points }. A badge has one size whatever the canvas's, stands beside
    // its point, never over it, and never over another badge.
    function placed(rows, size) {
        var u = M.clamp(Math.min(size.w, size.h) / 22, 9, 15), dots = [], badges = [], out = [];
        var into = function (v, half, most) { return (most < half * 2) ? most / 2 : M.clamp(v, half, most - half); };

        rows.forEach(function (row) {
            var p = row.place, x0 = Math.max(2, p.x), y0 = Math.max(2, p.y), x1 = Math.min(size.w - 2, p.x + p.w), y1 = Math.min(size.h - 2, p.y + p.h), item = { n: row.n, dot: null, frame: null };

            if ((p.x > size.w) || (p.y > size.h) || (p.x + p.w < 0) || (p.y + p.h < 0)) {
                return;
            }

            if (row.point) {
                item.dot = { x: M.clamp(p.x, 3, Math.max(3, size.w - 3)), y: M.clamp(p.y, 3, Math.max(3, size.h - 3)) };
                dots.push(item.dot);
            } else {
                // A hair-thin layer still gets a frame to see.
                x0 = Math.min(x0, Math.max(0, x1 - 8));
                y0 = Math.min(y0, Math.max(0, y1 - 8));
                item.frame = { x: x0, y: y0, w: Math.max(8, x1 - x0), h: Math.max(8, y1 - y0) };
            }

            out.push(item);
        });

        out.forEach(function (item) {
            var w = u * (2 + 0.45 * (String(item.n).length - 1)), h = u * 2, from = item.dot || item.frame, tries = [], best = null, d, a;

            function clear(b) {
                return badges.every(function (o) { return (Math.abs(o.x - b.x) >= (o.w + b.w) / 2 + 2) || (Math.abs(o.y - b.y) >= (o.h + b.h) / 2 + 2); })
                    && dots.every(function (o) { return (Math.abs(o.x - b.x) >= b.w / 2 + 4) || (Math.abs(o.y - b.y) >= b.h / 2 + 4); });
            }

            // A frame's corner and along its top edge; then around, further
            // out each time.
            for (d = 0; item.frame && (d <= item.frame.w); d += w + 3) {
                tries.push([from.x + d, from.y]);
            }

            for (d = u + 11; d < size.w + size.h; d += u) {
                for (a = -1; a < 7; a++) {
                    tries.push([from.x + Math.cos(a * Math.PI / 4) * d, from.y + Math.sin(a * Math.PI / 4) * d]);
                }
            }

            tries.some(function (t) {
                var b = { x: into(t[0], w / 2 + 2, size.w), y: into(t[1], h / 2 + 2, size.h), w: w, h: h };

                best = clear(b) ? b : null;

                return !!best;
            });
            // No room is left on a tiny picture: over what is there.
            item.badge = best || { x: into(from.x, w / 2 + 2, size.w), y: into(from.y, h / 2 + 2, size.h), w: w, h: h };
            item.line = [from.x, from.y];
            badges.push(item.badge);
        });

        return out;
    }

    // Paints them: magenta edged with white and dark, so they read on any
    // ground.
    function painted(g, marks) {
        var ink = '#c2006b';

        function stroke(path, dash) {
            [['rgba(0, 0, 0, 0.6)', 6, []], ['#ffffff', 4, []], [ink, 2.5, dash]].forEach(function (s) {
                g.beginPath();
                path();
                g.strokeStyle = s[0];
                g.lineWidth = s[1];
                g.setLineDash(s[2]);
                g.stroke();
            });
            g.setLineDash([]);
        }

        function pill(b, grow) {
            var r = b.h / 2 + grow, half = (b.w - b.h) / 2;

            g.beginPath();
            g.arc(b.x - half, b.y, r, Math.PI / 2, Math.PI * 1.5);
            g.arc(b.x + half, b.y, r, -Math.PI / 2, Math.PI / 2);
            g.closePath();
            g.fill();
        }

        marks.forEach(function (m) {
            if (m.frame) {
                stroke(function () { g.rect(m.frame.x, m.frame.y, m.frame.w, m.frame.h); }, [8, 5]);
            }

            stroke(function () {
                g.moveTo(m.line[0], m.line[1]);
                g.lineTo(m.badge.x, m.badge.y);
            }, []);
        });
        marks.forEach(function (m) {
            if (m.dot) {
                [['rgba(0, 0, 0, 0.6)', 6], ['#ffffff', 5], [ink, 3]].forEach(function (s) {
                    g.beginPath();
                    g.arc(m.dot.x, m.dot.y, s[1], 0, Math.PI * 2);
                    g.fillStyle = s[0];
                    g.fill();
                });
            }

            [['rgba(0, 0, 0, 0.6)', 1], ['#ffffff', 0], [ink, -2]].forEach(function (s) {
                g.fillStyle = s[0];
                pill(m.badge, s[1]);
            });
            g.fillStyle = '#ffffff';
            g.font = 'bold ' + Math.round(m.badge.h * 0.58) + 'px Arial, Helvetica, sans-serif';
            g.textAlign = 'center';
            g.textBaseline = 'middle';
            g.fillText(String(m.n), m.badge.x, m.badge.y + 1);
        });
    }

    function numbers(list, count) {
        return Array.isArray(list) && (list.length === count) && list.every(function (v) { return (typeof v === 'number') && isFinite(v); });
    }

    // The notes read back from the session storage: { last, notes }, a row
    // that is no note left out.
    function kept(json) {
        var got, seen = {}, out = [];

        try {
            got = JSON.parse(json || 'null');
        } catch (e) {
            got = null;
        }

        ((got && Array.isArray(got.notes)) ? got.notes : []).forEach(function (row) {
            var note = { n: row && row.n, text: text(row && row.text), scene: String((row && row.scene) || '') };

            if (!row || (Math.floor(row.n) !== row.n) || (row.n < 1) || (row.n > NUMBER_MAX) || seen[row.n] || !said(note.text) || (out.length >= MOST)) {
                return;
            }

            if (numbers(row.at, 2)) {
                note.at = row.at;
            } else if (numbers(row.box, 4)) {
                note.box = row.box;
            } else if (Array.isArray(row.layers) && row.layers.length && row.layers.every(function (id) { return typeof id === 'string'; })) {
                note.layers = row.layers;
                note.name = text(row.name);
            } else {
                return;
            }

            seen[row.n] = true;
            out.push(note);
        });

        return { last: out.reduce(function (most, note) { return Math.max(most, note.n); }, Number(got && got.last) || 0), notes: out };
    }

    X.notes = { MOST: MOST, TEXT_MAX: TEXT_MAX, text: text, length: length, said: said, board: board, point: point, area: area, moved: moved, sized: sized, next: next,
        refusal: refusal, boxPlace: boxPlace, barPlace: barPlace, pictured: pictured, placed: placed, kept: kept };

    // ---- the words on the screen ----

    function put(key, values) {
        return Object.keys(values).reduce(function (out, k) {
            return out.split('{' + k + '}').join(String(values[k]));
        }, t(key));
    }

    function countText(n) {
        return (n === 1) ? t('notesOne') : put('notesMany', { n: n });
    }

    // A place's words: "Title layer", "3 layers", "Area on the canvas",
    // with the scene's name when it is named. The layer's name comes last
    // in put(), so a name with braces stays as it is.
    function placeText(o) {
        var words = t('notesPoint');

        if (o.gone) {
            return t('notesGone');
        }

        if (o.count > 1) {
            words = put('notesLayers', { n: o.count });
        } else if (o.area) {
            words = t('notesArea');
        } else if (o.name || o.count) {
            words = o.name ? put('notesLayer', { name: o.name }) : t('assistLayer');
        }

        return words + (o.scene ? ' · ' + o.scene : '');
    }

    // ---- a note and the document ----

    // The upright box around the layers named, as they are now.
    function layersBox(doc, ids) {
        var r = M.bounds(doc.layers.filter(function (l) { return ids.indexOf(l.id) >= 0; }));

        return [r.x, r.y, r.w, r.h];
    }

    // What the document says of a note now: gone (its scene), index and
    // open (its scene), sceneName, layers (ids still there, the very ones
    // chosen) and top (the topmost layer under its middle), both read on
    // the open scene alone.
    proto.noteFacts = function (note) {
        var self = this, scenes = this.assistMarks(this.doc), index = -1, entry, out;

        scenes.forEach(function (s, i) {
            index = (s.mark === note.scene) ? i : index;
        });
        entry = scenes[index];
        out = { gone: !entry, index: index, open: !!entry && (index === Math.max(0, M.sceneIndex(this.doc))), sceneName: '', layers: [], top: null };

        if (entry && (scenes.length > 1)) {
            out.sceneName = M.sceneList(this.doc)[index].name || put('sceneName', { n: index + 1 });
        }

        if (entry && note.layers) {
            out.layers = note.layers.filter(function (id) { return (entry.layers[id] !== undefined) && (entry.layers[id] === note.marks[id]); });
        } else if (out.open) {
            out.top = self.noteTop(note.box ? [note.box[0] + note.box[2] / 2, note.box[1] + note.box[3] / 2] : note.at);
        }

        return out;
    };

    // The topmost layer drawn at p; a locked one too, which no press takes.
    proto.noteTop = function (p) {
        var layers = this.doc.layers.map(function (l) { return l.locked ? Object.assign({}, l, { locked: false }) : l; });
        var hit = M.hitLayer({ layers: layers }, p[0], p[1], 0, function (l, q, slack) {
            var type = (Editor.layerTypes || {})[l.type] || {};

            return !type.hit || type.hit(l, q, slack);
        });

        return hit ? X.find(this.doc, hit.id) : null;
    };

    proto.notePlace = function (note, f) {
        var own;

        f = f || this.noteFacts(note);

        // The name of the one layer left, as last seen: a closed scene's
        // layers are not the document's.
        if (note.layers && f.open && f.layers.length) {
            own = X.find(this.doc, f.layers[0]);
            note.name = own ? this.layerName(own) : note.name;
        }

        return placeText({
            gone: f.gone || (note.layers && !f.layers.length), count: f.layers.length, area: !!note.box,
            name: note.layers ? note.name : (f.top ? this.layerName(f.top) : ''), scene: f.open ? '' : f.sceneName
        });
    };

    // The notes with words, by number: a mark whose box was just opened is
    // none yet.
    proto.noteList = function () {
        return this.pins.filter(function (note) { return note.text !== ''; }).sort(function (a, b) { return a.n - b.n; });
    };

    // The rows a line carries (M.assistOutline() names their scenes).
    proto.notesTold = function () {
        var self = this;

        return this.noteList().map(function (note) {
            var f = self.noteFacts(note), row = { n: note.n, text: note.text, scene: f.index };

            if (note.layers) {
                row.layers = f.layers.slice();
            } else {
                row[note.box ? 'box' : 'at'] = (note.box || note.at).slice();

                if (f.top) {
                    row.layer = f.top.id;
                }
            }

            return row;
        });
    };

    // The canvas's picture pic with the numbers of the notes told (rows of
    // notesTold()) drawn on a copy: marks names those it shows, as a note of
    // a closed scene has no place in it. pic itself when it shows none or
    // the copy does not fit.
    proto.notePicture = function (pic, rows) {
        var self = this, flat = this.assistPicFlat, copy, marks, data, g, size;

        if (!flat) {
            return pic;
        }

        size = { w: flat.canvas.width, h: flat.canvas.height };
        marks = placed(rows.filter(function (row) { return row.scene === Math.max(0, M.sceneIndex(self.doc)); }).map(function (row) {
            var place = row.at || row.box || layersBox(self.doc, row.layers);

            return { n: row.n, point: !!row.at, place: pictured(place, flat.box, size) };
        }), size);

        if (!marks.length) {
            return pic;
        }

        try {
            copy = document.createElement('canvas');
            copy.width = size.w;
            copy.height = size.h;
            g = copy.getContext('2d');
            g.drawImage(flat.canvas, 0, 0);
            painted(g, marks);
            data = M.assistPictureFit(function (quality) { return copy.toDataURL('image/jpeg', quality); });
        } catch (e) {
            data = '';
        }

        return data ? Object.assign({}, pic, { data: data, marks: marks.map(function (m) { return m.n; }) }) : pic;
    };

    // Why the line cannot go now, '' when it can: told before anything is
    // sent, with the note's number.
    proto.noteStops = function () {
        var self = this, named = {}, count = 0, names = M.sceneList(this.doc).map(function (s, i) { return text(s.name).slice(0, 80) || String(i + 1); }), out = '';

        this.noteClose('keep');
        this.noteList().some(function (note) {
            var f = self.noteFacts(note), key;

            (f.open ? f.layers.concat(f.top ? [f.top.id] : []) : []).forEach(function (id) {
                count += named[id] ? 0 : 1;
                named[id] = true;
            });
            f.over = count > M.ASSIST_LAYERS;
            f.twin = names.filter(function (name) { return name === names[f.index]; }).length > 1;
            f.board = self.noteBoard();
            key = refusal(note, f);
            out = key ? put(key, { n: note.n }) : '';

            return !!key;
        });

        return out;
    };

    proto.noteBoard = function () {
        return board(M.saveBox(this.doc));
    };

    // ---- kept in the session storage ----

    proto.noteKey = function () {
        return this.opts.fileId ? KEPT + (Number((config().assistant || {}).who) || 0) + '.' + this.opts.fileId : '';
    };

    proto.noteSave = function () {
        var self = this, key = this.noteKey(), scenes, list = this.noteList(), json;

        if (!key || !this.ready) {
            return;
        }

        scenes = this.assistMarks(this.doc);
        json = list.length ? JSON.stringify({ last: this.noteLast, notes: list.map(function (note) {
            var f = self.noteFacts(note), row = { n: note.n, text: note.text, scene: f.gone ? '-' : scenes[f.index].id };

            ['at', 'box', 'layers', 'name'].forEach(function (k) {
                if (note[k]) {
                    row[k] = note[k];
                }
            });

            return row;
        }) }) : '';

        if (json === this.noteKeptJson) {
            return;
        }

        this.noteKeptJson = json;

        try {
            if (json) {
                window.sessionStorage.setItem(key, json);
            } else {
                window.sessionStorage.removeItem(key);
            }
        } catch (e) {
            // A browser that keeps nothing: the notes last while it is open.
        }
    };

    // The notes follow the file: read when a canvas opens, taken along when
    // its first Save gives it a file, changed when another one opens here.
    proto.noteFollow = function () {
        var key = this.noteKey(), was = this.noteKeptAs, same = (was !== null) && (this.noteHistory === this.history), got, scenes;

        this.noteHistory = this.history;

        if (key === was) {
            return;
        }

        this.noteKeptAs = key;
        this.noteKeptJson = '';

        if (same) {
            try {
                if (was) {
                    window.sessionStorage.removeItem(was);
                }
            } catch (e) {
                // Nothing was kept.
            }

            return;
        }

        try {
            got = kept(key ? window.sessionStorage.getItem(key) : '');
        } catch (e) {
            got = kept('');
        }

        scenes = this.assistMarks(this.doc);
        this.noteLast = got.last;
        this.pins = got.notes.map(function (note) {
            var entry = scenes.filter(function (s) { return s.id === note.scene; })[0];

            note.scene = entry ? entry.mark : -1;
            note.marks = {};
            (note.layers || []).forEach(function (id) { note.marks[id] = entry ? entry.layers[id] : 0; });

            return note;
        });
    };

    // ---- adding, moving, removing ----

    // Whether the notes show: the Assistant tab is open and the stage shows
    // the canvas as it is.
    proto.notesOn = function () {
        var sheet = !!this.actObject && !this.actObject();

        return this.ready && !this.failed && !this.finished && !this.lv && this.assistOffered() && !(config().assistant || {}).off && (this.assistTab === 'assistant')
            && (!sheet || !!this.sheetOpen) && !this.cropping() && !(this.layerCropping && this.layerCropping()) && !this.recording;
    };

    // kind: at, box or '' (nothing is being placed).
    proto.noteArming = function (kind) {
        this.noteClose('keep');
        this.noteArm = (this.noteArm === kind) ? '' : kind;
        this.noteSay(this.noteArm ? t((kind === 'at') ? 'notesPress' : 'notesDrag') : '');
        this.renderNotes();
    };

    proto.noteAdd = function (place) {
        var entry = this.assistScene(), note;

        this.noteArm = '';
        this.noteClose('keep');

        if (!place || (this.pins.length >= MOST)) {
            this.renderNotes();
            return;
        }

        note = Object.assign({ n: next(this.pins, this.noteLast), text: '', scene: entry.mark, marks: {} }, place);
        (note.layers || []).forEach(function (id) { note.marks[id] = entry.layers[id]; });
        this.noteLast = note.n;
        this.pins.push(note);
        // Names its layer while its scene is open.
        this.notePlace(note);
        this.noteOpen(note);
        this.noteSay('');
    };

    // From the keyboard: in the middle of what shows of the canvas, an area
    // a third of it wide and tall.
    proto.noteAtMiddle = function (kind) {
        var room = this.noteRoom(), k = this.view.k, vr = this.viewRect(), b = this.noteBoard(), v = this.view;
        var of = function (x, y) { return point([(x - v.x) / k + vr.x, (y - v.y) / k + vr.y], b); };
        var a = of(0, 0), z = of(room.w, room.h), w = z[0] - a[0], h = z[1] - a[1];

        if (kind === 'at') {
            this.noteAdd({ at: point([a[0] + w / 2, a[1] + h / 2], b) });
        } else {
            this.noteAdd({ box: area([a[0] + w / 3, a[1] + h / 3], [a[0] + Math.max(1, w * 2 / 3), a[1] + Math.max(1, h * 2 / 3)], b) || [b.x, b.y, b.w, b.h] });
        }
    };

    proto.noteDrop = function (note) {
        // Taken away from its mark while its box is open.
        if (this.noteBox && (this.noteBox.note === note)) {
            this.noteBox.el.remove();
            this.noteBox = null;
        }

        this.pins = this.pins.filter(function (one) { return one !== note; });
        this.noteChanged();
    };

    proto.noteClear = function () {
        this.noteArm = '';
        this.noteClose('drop');
        this.pins = [];
        this.noteChanged();
    };

    // The notes changed: kept, and drawn on the stage and in the panel.
    proto.noteChanged = function () {
        this.noteSave();
        this.renderNotes();

        if (this.assistBox && this.notesOn()) {
            this.assistScopeRow();
        }
    };

    proto.noteSay = function (words) {
        if (this.noteUi) {
            this.noteUi.say.textContent = words;
        }
    };

    // ---- the box of a note's words ----

    proto.noteOpen = function (note) {
        var self = this, count, done, field, box, id = 'pgie-note-' + note.n;

        if (this.noteBox && (this.noteBox.note === note)) {
            this.noteBox.field.focus();
            return;
        }

        this.noteClose('keep');
        count = el('span', { class: 'pgie-notelen', id: id + '-len', role: 'status' });
        field = el('textarea', { class: 'pgie-notefield', rows: '2', placeholder: t('notesAsk'), 'aria-label': t('notesAsk'), 'aria-describedby': id + '-len' });
        done = X.button('pgie-btn pgie-primary pgie-sm', t('notesDone'), null, function () { self.noteClose('keep'); }, true);
        box = el('div', { class: 'pgie-notebox', role: 'dialog', 'aria-labelledby': id }, [
            el('p', { class: 'pgie-notehead', id: id }, [
                el('span', { class: 'pgie-noten', text: String(note.n), 'aria-hidden': 'true' }),
                el('span', { class: 'pgie-notesay', text: put('notesName', { n: note.n }) + ': ' }),
                el('span', { class: 'pgie-noteplace', text: this.notePlace(note) })
            ]),
            field,
            el('div', { class: 'pgie-noterow' }, [
                X.button('pgie-ibtn sm', put('notesRemove', { n: note.n }), 'trash', function () { self.noteClose('drop'); }), count, el('span', { class: 'pgie-grow' }), done
            ])
        ]);
        field.value = note.text;

        function measure() {
            var n = length(text(field.value)), over = n > TEXT_MAX;

            count.textContent = (n > TEXT_MAX - 100) ? n + ' / ' + TEXT_MAX : '';
            box.classList.toggle('pgie-over', over);
            field.setAttribute('aria-invalid', over ? 'true' : 'false');
            done.disabled = over || !said(text(field.value));
        }

        field.addEventListener('input', measure);
        box.addEventListener('keydown', function (e) {
            if (e.isComposing) {
                return;
            }

            if (e.key === 'Escape') {
                e.preventDefault();
                e.stopPropagation();
                self.noteClose('escape');
            } else if ((e.key === 'Enter') && (e.target === field)) {
                e.preventDefault();
                e.stopPropagation();

                if (!done.disabled) {
                    self.noteClose('keep');
                }
            } else if ((e.key === 'Delete') || (e.key === 'Backspace')) {
                e.stopPropagation();
            }
        });
        this.noteBox = { note: note, el: box, field: field };
        this.renderNotes();
        this.noteUi.root.appendChild(box);
        measure();
        this.notesDraw();
        field.focus({ preventScroll: true });
    };

    // Shuts the box. keep: its words are the note's; escape: words a note
    // had before stay as they were; drop: the note goes. A mark left with
    // no words goes in every case.
    proto.noteClose = function (how) {
        var box = this.noteBox, note, words, held;

        if (!box) {
            return;
        }

        this.noteBox = null;
        note = box.note;
        words = text(box.field.value);
        held = box.el.contains(document.activeElement);

        if (said(words) && ((how === 'keep') || !note.text)) {
            note.text = words;
        }

        box.el.remove();

        if ((how === 'drop') || !note.text) {
            this.noteDrop(note);
        } else {
            this.noteChanged();
        }

        // The focus goes on where the box was: its mark, else the bar.
        if (held && this.noteUi) {
            held = this.noteEls[note.n] ? this.noteEls[note.n].mark : this.noteUi.pin;
            (held.disabled || !held.offsetParent ? this.stage : held).focus({ preventScroll: true });
        }
    };

    // ---- the marks on the stage ----

    // The stage's free part: left of a sheet at its side, above one along
    // its bottom, the play bar and, with bar, the notes' own bar.
    proto.noteRoom = function () {
        return { w: this.stage.clientWidth - this.panelCover(), h: Math.max(60, this.stage.clientHeight - (this.noteInset || 0)) };
    };

    proto.noteMark = function (note) {
        var self = this, els = this.noteEls[note.n], hold = null, dropped = 0, mark;

        if (els) {
            return els;
        }

        mark = el('button', { type: 'button', class: 'pgie-noten pgie-notemark', text: String(note.n), 'aria-describedby': 'pgie-notes-keys', onclick: function () {
            if (Date.now() - dropped > 300) {
                self.noteOpen(note);
            }
        } });
        els = this.noteEls[note.n] = { note: note, mark: mark, frame: note.at ? null : el('div', { class: 'pgie-noteframe' }) };

        mark.addEventListener('pointerdown', function (e) {
            if ((e.button > 0) || note.layers) {
                return;
            }

            hold = { id: e.pointerId, x: e.clientX, y: e.clientY, from: note.box ? { box: note.box } : { at: note.at }, slop: (e.pointerType === 'touch') ? 8 : 4, moves: false };

            try {
                mark.setPointerCapture(e.pointerId);
            } catch (err) {
                // The pointer is already gone.
            }
        });
        mark.addEventListener('pointermove', function (e) {
            if (!hold || (hold.id !== e.pointerId) || (!hold.moves && (Math.hypot(e.clientX - hold.x, e.clientY - hold.y) < hold.slop))) {
                return;
            }

            hold.moves = true;
            Object.assign(note, moved(hold.from, (e.clientX - hold.x) / self.view.k, (e.clientY - hold.y) / self.view.k, self.noteBoard()));
            self.notesDraw();
        });
        ['pointerup', 'pointercancel'].forEach(function (type) {
            mark.addEventListener(type, function (e) {
                if (hold && hold.moves) {
                    dropped = Date.now();

                    if (e.type === 'pointercancel') {
                        Object.assign(note, hold.from);
                    }

                    self.noteChanged();
                }

                hold = null;
            });
        });
        mark.addEventListener('keydown', function (e) { self.noteMarkKey(e, note); });

        if (els.frame) {
            this.noteUi.marks.appendChild(els.frame);
        }

        this.noteUi.marks.appendChild(mark);

        return els;
    };

    // The arrows move a mark, Alt with one sizes an area, Delete takes the
    // note away; none of them reaches the layers chosen.
    proto.noteMarkKey = function (e, note) {
        var dir = /^Arrow/.test(e.key) ? M.nudgeStep(e.key.slice(5).toLowerCase(), e.shiftKey) : null;

        if ((e.key === 'Delete') || (e.key === 'Backspace')) {
            this.noteDrop(note);
            (this.noteUi.pin.disabled ? this.stage : this.noteUi.pin).focus({ preventScroll: true });
        } else if (dir && !e.ctrlKey && !e.metaKey) {
            if (note.box && e.altKey) {
                note.box = sized(note.box, dir[0], dir[1], this.noteBoard());
            } else if (!note.layers) {
                Object.assign(note, moved(note, dir[0], dir[1], this.noteBoard()));
            }

            this.noteChanged();
            this.noteSay((note.box || note.at || []).join(', '));
        } else {
            return;
        }

        e.preventDefault();
        e.stopPropagation();
    };

    // A chip pressed: its scene opened, its mark brought into the free part
    // of the stage and given the focus.
    proto.noteShow = function (note) {
        var f = this.noteFacts(note), els;

        if (f.gone) {
            return;
        }

        if (!f.open) {
            this.openScene(M.sceneList(this.doc)[f.index].id);
        }

        els = this.noteEls[note.n];

        if (!els) {
            return;
        }

        this.noteInView(els.at);
        els.mark.classList.remove('pgie-notecall');
        void els.mark.offsetWidth;
        els.mark.classList.add('pgie-notecall');
        els.mark.focus({ preventScroll: true });

        // On a phone the talk leaves the canvas a strip: the note's box,
        // which folds the talk, shows the mark at a size to see.
        if (window.matchMedia && window.matchMedia(PHONE).matches) {
            this.noteOpen(note);
        }
    };

    // The view moved until at { x, y }, a place on the stage, stands in its
    // free part.
    proto.noteInView = function (at) {
        var room = this.noteRoom();

        if ((at.x < 0) || (at.y < 0) || (at.x > room.w) || (at.y > room.h)) {
            this.fitMode = false;
            this.view = { k: this.view.k, x: this.view.x + room.w / 2 - at.x, y: this.view.y + room.h / 2 - at.y };
            this.renderView();
        }
    };

    // The parts on the stage, made once: the marks, the bar and a line for
    // a screen reader.
    proto.noteParts = function () {
        var self = this, ui = this.noteUi, bar;

        if (ui) {
            return ui;
        }

        var item = function (icon, label, act) { return X.button('pgie-act', t(label), icon, act, true); };
        // A press of a key (no click count) has no point to place at.
        var place = function (kind) {
            return function (e) {
                if (e.detail === 0) {
                    self.noteAtMiddle(kind);
                } else {
                    self.noteArming(kind);
                }
            };
        };

        ui = this.noteUi = {
            pin: item('notepin', 'notesPin', place('at')), box: item('notearea', 'notesMark', place('box')),
            sel: item('notelayers', 'notesSel', function () { self.noteAdd({ layers: self.sel.slice() }); }),
            count: el('span', { class: 'pgie-notecount', role: 'status' }), clear: item('trash', 'notesClear', function () {
                self.noteClear();
                ui.pin.focus({ preventScroll: true });
            }),
            marks: el('div', { class: 'pgie-notemarks', role: 'group', 'aria-label': t('notesBar') }), say: el('p', { class: 'pgie-notesay', role: 'status' })
        };
        bar = X.arrowKeys(el('div', { class: 'pgie-acts pgie-notebar', role: 'toolbar', 'aria-label': t('notesBar') }, [ui.pin, ui.box, ui.sel, ui.count, ui.clear]));
        bar.addEventListener('keydown', function (e) {
            if ((e.key === 'Delete') || (e.key === 'Backspace')) {
                e.stopPropagation();
            }
        });
        ui.bar = bar;
        ui.wrap = el('div', { class: 'pgie-notewrap' }, [bar]);
        ui.root = el('div', { class: 'pgie-notes' }, [ui.marks, ui.wrap, ui.say, el('p', { class: 'pgie-notesay', id: 'pgie-notes-keys', text: t('notesKeys') })]);
        // What stands here takes its own presses, not the stage's tool; the
        // wheel still moves the view.
        ['pointerdown', 'pointerup', 'dblclick'].forEach(function (type) {
            ui.root.addEventListener(type, function (e) { e.stopPropagation(); });
        });
        ui.root.addEventListener('contextmenu', function (e) {
            if (e.target.tagName !== 'TEXTAREA') {
                e.preventDefault();
            }
        });
        this.stage.appendChild(ui.root);
        // A press elsewhere shuts the open box and keeps its words.
        this.dialog.addEventListener('pointerdown', function (e) {
            var box = self.noteBox, els = box && self.noteEls[box.note.n];

            if (box && !box.el.contains(e.target) && !(els && els.mark.contains(e.target))) {
                self.noteClose('keep');
            }
        }, true);
        // The faded mark of a sent note goes with the next press elsewhere,
        // a key's press of a button too; its own chip takes its press itself.
        ['pointerdown', 'click'].forEach(function (type) {
            self.dialog.addEventListener(type, function (e) {
                if (self.noteGhost && !(e.target.closest && e.target.closest('.pgie-notewent'))) {
                    self.noteFade(null);
                }
            }, true);
        });

        // The sheet of a phone grows with the talk, with no redraw.
        if ((typeof ResizeObserver !== 'undefined') && this.panel) {
            this.noteSizer = new ResizeObserver(function () { self.renderNotes(); });
            this.noteSizer.observe(this.panel);
        }

        return ui;
    };

    // Drawn with every drawing of the stage.
    proto.renderNotes = function () {
        var ui, s, p, n, on, bottom, at;

        if (!this.ready || this.lv || this.finished || !this.assistOffered()) {
            if (this.noteUi) {
                this.noteUi.root.hidden = true;
            }

            this.noteInset = 0;
            return;
        }

        this.noteFollow();
        this.noteSave();
        on = this.notesOn();

        if (!on && !this.noteUi) {
            return;
        }

        ui = this.noteParts();
        ui.root.hidden = !on;

        if (!on) {
            this.noteArm = '';
            this.noteRubber(null);
            this.noteClose('keep');
            this.noteFade(null);
        }

        this.stage.classList.toggle('pgie-noting', on && !!this.noteArm);
        this.root.classList.toggle('pgie-noteson', on);
        // On a phone the talk folds to its tab row meanwhile, so the canvas
        // has the room to place, move and write a note on, and to show a
        // sent one.
        this.root.classList.toggle('pgie-noteplacing', on && !!(this.noteArm || this.noteBox || this.noteGhost));
        n = this.noteList().length;
        ui.pin.setAttribute('aria-pressed', (this.noteArm === 'at') ? 'true' : 'false');
        ui.box.setAttribute('aria-pressed', (this.noteArm === 'box') ? 'true' : 'false');
        [ui.pin, ui.box, ui.sel].forEach(function (b, i) {
            var full = this.pins.length >= MOST, none = (i === 2) && !this.sel.length;

            b.disabled = full || none;
            b.title = full ? t('notesFull') : (none ? t('assistNoChoice') : b.textContent);
        }, this);
        ui.clear.disabled = !n;

        if (ui.count.textContent !== (n ? countText(n) : '')) {
            ui.count.textContent = n ? countText(n) : '';
        }

        bottom = 0;

        if (on) {
            // Above what lies along the stage's bottom: the play bar, a
            // phone's sheet and the selection's bar over it.
            bottom = this.stageInset || 0;
            s = this.stage.getBoundingClientRect();
            p = this.panel.getBoundingClientRect();

            if ((p.height > 0) && (p.top > s.top) && (p.top < s.bottom) && (p.left <= s.left + 1)) {
                bottom = Math.max(bottom, Math.round(s.bottom - p.top));
            }

            if (this.actWrap && !this.actObject() && this.actBar.offsetHeight) {
                bottom += this.actBar.offsetHeight + 6;
            }

            at = barPlace(this.stage.clientHeight, bottom);
            ui.wrap.classList.toggle('pgie-notelow', at.low);
            ui.wrap.style.bottom = at.bottom + 'px';
            ui.wrap.style.right = (this.panelCover() + 8) + 'px';
            bottom = at.bottom + ui.bar.offsetHeight;
        }

        // A fitted canvas stays clear of the bar.
        if (bottom !== this.noteInset) {
            this.noteInset = bottom;

            if (this.fitMode) {
                this.fit();
                return;
            }
        }

        this.notesDraw();
    };

    // The marks at their places in the view, and the open box beside its.
    proto.notesDraw = function () {
        var self = this, vr = this.viewRect(), v = this.view, seen = {}, on = !!this.noteUi && !this.noteUi.root.hidden, at, r;

        (on ? this.pins : []).forEach(function (note) {
            var f = self.noteFacts(note), els, b = note.box, open = !!self.noteBox && (self.noteBox.note === note), place;

            if (!f.open || (note.layers && !f.layers.length)) {
                return;
            }

            if (note.layers) {
                b = layersBox(self.doc, f.layers);
            }

            seen[note.n] = true;
            els = self.noteMark(note);
            els.at = { x: ((b || note.at)[0] - vr.x) * v.k + v.x, y: ((b || note.at)[1] - vr.y) * v.k + v.y };
            els.mark.style.transform = 'translate(' + els.at.x + 'px, ' + els.at.y + 'px)';
            els.mark.classList.toggle('on', open);
            els.mark.classList.toggle('pgie-notefixed', !!note.layers);
            place = self.notePlace(note, f);
            els.mark.setAttribute('aria-label', put('notesName', { n: note.n }) + ': ' + (note.text ? note.text + '. ' : '') + place);

            if (els.frame) {
                els.frame.style.transform = els.mark.style.transform;
                els.frame.style.width = (b[2] * v.k) + 'px';
                els.frame.style.height = (b[3] * v.k) + 'px';
            }

            if (open) {
                at = els.at;
                self.noteBox.el.querySelector('.pgie-noteplace').textContent = place;
            }
        });

        Object.keys(this.noteEls).forEach(function (n) {
            var els = self.noteEls[n];

            if (!seen[n] || (self.pins.indexOf(els.note) < 0)) {
                els.mark.remove();

                if (els.frame) {
                    els.frame.remove();
                }

                delete self.noteEls[n];
            }
        });

        this.noteFadeDraw();

        if (this.noteBox && at) {
            r = boxPlace(at, { w: this.noteBox.el.offsetWidth, h: this.noteBox.el.offsetHeight }, this.noteRoom());
            this.noteBox.el.style.transform = 'translate(' + r.x + 'px, ' + r.y + 'px)';
        }
    };

    // ---- where a sent note's mark stood ----

    // A sent line's note as the document knows it now, a note as pins hold
    // them; null when it cannot be told that it stood on this canvas. A line
    // sent since the canvas opened is known by the marks kept with it; an
    // earlier one by its file, its scene's name and its layers' ids.
    proto.noteWent = function (item, row) {
        var kept = this.noteSent[Number(item.id) || 0], note = { n: row.n, text: row.text, at: row.at, box: row.box, layers: row.layers, name: row.name, marks: {} }, scenes, found;

        if (kept && kept.notes[row.n] && (kept.history === this.history)) {
            return Object.assign(note, kept.notes[row.n]);
        }

        if (!this.opts.fileId || (Number(item.notes_file) !== Number(this.opts.fileId))) {
            return null;
        }

        scenes = this.assistMarks(this.doc);
        found = M.sceneList(this.doc).map(function (s, i) { return i; }).filter(function (i) {
            var name = (scenes.length > 1) ? text(M.sceneList(this.doc)[i].name).slice(0, 80) : '';

            return (name === row.scene) || (!name && (scenes.length > 1) && (String(i + 1) === row.scene));
        }, this);

        // Scenes that share the name, or one that had none: not told apart.
        if ((found.length > 1) || (!found.length && (!row.scene || (scenes.length === 1)))) {
            return null;
        }

        note.scene = found.length ? scenes[found[0]].mark : -1;
        (note.layers || []).forEach(function (id) { note.marks[id] = found.length ? scenes[found[0]].layers[id] : 0; });

        return note;
    };

    // noteFacts() of a sent note, gone also when nothing of its place is
    // left: its layers deleted, its point or area off the canvas's size now.
    proto.noteWentFacts = function (note) {
        var f = this.noteFacts(note), b = this.noteBoard(), a = note.box || (note.at ? note.at.concat(0, 0) : null);

        f.gone = f.gone || !!(note.layers && !f.layers.length) || !!(a && ((a[0] > b.x + b.w) || (a[1] > b.y + b.h) || (a[0] + a[2] < b.x) || (a[1] + a[3] < b.y)));

        return f;
    };

    // Shows the faded mark of a sent note { id (its line), n, note }; null
    // takes it away. The same one pressed again takes it away too.
    proto.noteFade = function (went) {
        var was = this.noteGhost, f, chip;

        if (was) {
            this.noteGhost = null;
            was.mark.remove();

            if (was.frame) {
                was.frame.remove();
            }

            this.noteSay('');
            this.noteWentMark(was, false);
            this.renderNotes();

            // On a phone the talk is back: the focus goes on at its chip.
            chip = was.away && !went && this.noteWentChip(was);

            if (chip && (!document.activeElement || (document.activeElement === document.body) || (document.activeElement === this.stage))) {
                chip.focus();
            }
        }

        if (!went || !this.notesOn()) {
            return;
        }

        this.noteClose('keep');
        f = this.noteWentFacts(went.note);

        if (f.gone) {
            this.noteSay(put('notesName', { n: went.n }) + ': ' + t('notesGone'));
            return;
        }

        if (!f.open) {
            this.openScene(M.sceneList(this.doc)[f.index].id);
        }

        went.mark = el('span', { class: 'pgie-noten pgie-notemark pgie-notefade', text: String(went.n), 'aria-hidden': 'true' });
        went.frame = went.note.at ? null : el('div', { class: 'pgie-noteframe pgie-notefade' });
        [went.frame, went.mark].forEach(function (part) {
            if (part) {
                this.noteUi.marks.appendChild(part);
            }
        }, this);
        this.noteGhost = went;
        this.renderNotes();

        if (this.noteGhost !== went) {
            return;
        }

        this.noteInView(went.at);
        went.mark.classList.add('pgie-notecall');
        this.noteWentMark(went, true);
        this.noteSay(put('notesStood', { n: went.n }));

        // On a phone the talk with the chip folds meanwhile.
        chip = this.noteWentChip(went);

        if (chip && !chip.offsetParent) {
            went.away = true;
            this.stage.focus({ preventScroll: true });
        }
    };

    // The faded mark in the view; it goes when its place does (an undo, a
    // layer deleted, another scene).
    proto.noteFadeDraw = function () {
        var went = this.noteGhost, vr = this.viewRect(), v = this.view, f, b;

        if (!went) {
            return;
        }

        f = this.noteWentFacts(went.note);

        if (f.gone || !f.open) {
            this.noteFade(null);
            return;
        }

        b = went.note.at || went.note.box || layersBox(this.doc, f.layers);
        went.at = { x: (b[0] - vr.x) * v.k + v.x, y: (b[1] - vr.y) * v.k + v.y };
        went.mark.style.transform = 'translate(' + went.at.x + 'px, ' + went.at.y + 'px)';

        if (went.frame) {
            went.frame.style.transform = went.mark.style.transform;
            went.frame.style.width = (b[2] * v.k) + 'px';
            went.frame.style.height = (b[3] * v.k) + 'px';
        }
    };

    // The chip of a sent note as the talk draws it now.
    proto.noteWentChip = function (went) {
        return this.assistParts().holder.querySelector('.pgie-notewent[data-note="' + went.id + '-' + went.n + '"]');
    };

    proto.noteWentMark = function (went, on) {
        var chip = this.noteWentChip(went);

        if (chip) {
            chip.setAttribute('aria-pressed', on ? 'true' : 'false');
        }
    };

    // A line drawn that is newer than those before: the talk moved on.
    proto.noteTalkAt = function (item) {
        var id = Number(item && item.id) || 0;

        if (id > this.noteTalkLast) {
            this.noteTalkLast = id;
            this.noteFade(null);
        }
    };

    // ---- the Assistant tab's panel ----

    // A line with notes is about the whole canvas; "Go on" carries none.
    var assistScope = proto.assistScope, assistParts = proto.assistParts, assistScopeRow = proto.assistScopeRow, assistLineSent = proto.assistLineSent,
        assistShow = proto.assistShow, assistUnder = proto.assistUnder, assistExtra = proto.assistExtra;

    proto.assistScope = function (goOn) {
        return (!goOn && this.noteList().length) ? 'canvas' : assistScope.call(this);
    };

    // The bar and the marks come and go with the tab, which draws the panel
    // alone.
    proto.assistShow = function () {
        assistShow.apply(this, arguments);
        this.renderNotes();
    };

    // The chips' row, between the scope and the writing box.
    proto.assistParts = function () {
        var parts = assistParts.call(this);

        if (!parts.notes) {
            parts.notes = el('div', { class: 'pgie-notechips', role: 'list', 'aria-label': t('notesBar'), hidden: 'hidden' });
            parts.holder.insertBefore(parts.notes, parts.foot);
        }

        return parts;
    };

    proto.assistScopeRow = function () {
        var box = this.assistParts().scope, n = this.noteList().length;

        assistScopeRow.call(this);

        if (n) {
            Array.prototype.forEach.call(box.querySelectorAll('button'), function (b) {
                b.disabled = true;
                b.title = t('notesScope');
            });
            box.querySelector('.pgie-atarget').textContent = countText(n);
        }

        this.noteChips();
    };

    // A number, the words on one line and the place under them.
    function lines(n, words, place) {
        return [el('span', { class: 'pgie-noten', text: String(n), 'aria-hidden': 'true' }), el('span', { class: 'pgie-notewords' }, [el('span', { text: words }), el('small', { text: place })])];
    }

    // Drawn again only when what they say changed, the focus kept on the
    // same chip, else on the one in its place.
    proto.noteChips = function () {
        var self = this, box = this.assistParts().notes, list = this.noteList(), rows, key, at, back;

        rows = list.map(function (note) { return [note.n, note.text, self.notePlace(note)]; });
        key = JSON.stringify(rows);

        if (key === this.noteChipKey) {
            return;
        }

        this.noteChipKey = key;
        at = Array.prototype.indexOf.call(box.querySelectorAll('button'), document.activeElement);
        box.textContent = '';
        box.hidden = !list.length;
        list.forEach(function (note, i) {
            var show = el('button', { type: 'button', class: 'pgie-noteshow', title: note.text, 'aria-label': put('notesName', { n: note.n }) + ': ' + note.text + '. ' + rows[i][2] + '. ' + t('notesShow'),
                onclick: function () { self.noteShow(note); } }, lines(note.n, note.text, rows[i][2]));
            var chip = el('div', { class: 'pgie-notechip', role: 'listitem' }, [show, X.button('pgie-ibtn sm', put('notesRemove', { n: note.n }), 'close', function () { self.noteDrop(note); })]);

            // Delete on a chip takes its note, never the layers chosen.
            chip.addEventListener('keydown', function (e) {
                if ((e.key === 'Delete') || (e.key === 'Backspace')) {
                    e.preventDefault();
                    e.stopPropagation();
                    self.noteDrop(note);
                }
            });
            box.appendChild(chip);
        });

        if (at >= 0) {
            back = box.querySelectorAll('button');

            if (back.length) {
                back[Math.min(at, back.length - 1)].focus({ preventScroll: true });
            } else if (this.assistTalk) {
                this.assistTalk.focus();
            }
        }
    };

    // A line's fields asked for: which scene and layers its notes stand on
    // is kept with what it goes with, for the sent line's chips.
    proto.assistExtra = function () {
        var out = assistExtra.apply(this, arguments), stood = { history: this.history, notes: {} };

        this.pins.forEach(function (note) { stood.notes[note.n] = { scene: note.scene, marks: note.marks }; });
        this.assistAsked.stood = stood;

        return out;
    };

    // The line went out: the notes that went with it leave the canvas. One
    // written or moved while it was under way stays for the next line.
    proto.assistLineSent = function (id, line) {
        var self = this, sent = (line && line.notes) || [];

        assistLineSent.call(this, id, line);
        this.noteFade(null);

        if (sent.length) {
            this.noteSent[id] = line.stood;
            this.pins = this.pins.filter(function (note) {
                var row = sent.filter(function (one) { return one.n === note.n; })[0];

                return !row || (row.text !== note.text) || (JSON.stringify(row.at || row.box || 0) !== JSON.stringify(note.at || note.box || 0));
            });
            this.noteChanged();
        }
    };

    // Under a line sent with notes: its notes, as they were told, each a
    // press that shows where it stood; one of another canvas is only read.
    proto.assistOwn = function (item) {
        var self = this, notes = Array.isArray(item && item.notes) ? item.notes : [];

        this.noteTalkAt(item);

        return notes.length ? el('ul', { class: 'pgie-notesent' }, notes.map(function (row) {
            var place = placeText({ count: (row.layers || []).length, area: !!row.box, name: row.name, scene: row.scene }), chip, small, known = self.noteWent(item, row);

            // The place, and whether it is still there.
            function words() {
                var note = self.noteWent(item, row), here = place + ((note && self.noteWentFacts(note).gone) ? ' · ' + t('notesGone') : '');

                small.textContent = here;
                chip.setAttribute('aria-label', put('notesName', { n: row.n }) + ': ' + row.text + '. ' + here + '. ' + t('notesShow'));

                return note;
            }

            if (!known) {
                return el('li', {}, lines(row.n, row.text, place));
            }

            chip = el('button', { type: 'button', class: 'pgie-notewent', 'data-note': item.id + '-' + row.n, onclick: function () {
                var on = self.noteGhost, note = words();

                self.noteFade((note && !(on && (on.id === item.id) && (on.n === row.n))) ? { id: item.id, n: row.n, note: note } : null);
            } }, lines(row.n, row.text, place));
            small = chip.querySelector('small');
            // Before the line's own bar, which would take the first Escape.
            chip.addEventListener('keydown', function (e) {
                if ((e.key === 'Escape') && !e.isComposing && self.noteGhost) {
                    e.preventDefault();
                    e.stopPropagation();
                    self.noteFade(null);
                }
            });
            chip.setAttribute('aria-pressed', (self.noteGhost && (self.noteGhost.id === item.id) && (self.noteGhost.n === row.n)) ? 'true' : 'false');
            words();

            return el('li', {}, [chip]);
        })) : null;
    };

    proto.assistUnder = function (item) {
        this.noteTalkAt(item);

        return assistUnder.apply(this, arguments);
    };

    // ---- placing with the pointer ----

    var onDown = proto.onDown, onMove = proto.onMove, onUp = proto.onUp, onDouble = proto.onDouble;

    proto.onDown = function (e) {
        // A second finger: the view moves, nothing is placed.
        if (this.noteDrag) {
            this.noteRubber(null);
        } else if (this.noteArm && this.ready && (e.button === 0) && !this.space && !Object.keys(this.pointers).length) {
            e.preventDefault();
            this.pointers[e.pointerId] = { x: e.clientX, y: e.clientY };
            this.noteDrag = { id: e.pointerId, x: e.clientX, y: e.clientY, from: this.toDoc(e.clientX, e.clientY) };

            try {
                this.stage.setPointerCapture(e.pointerId);
            } catch (err) {
                // The pointer is already gone.
            }

            return;
        }

        onDown.call(this, e);
    };

    proto.onMove = function (e) {
        var d = this.noteDrag, box;

        if (!d || (d.id !== e.pointerId)) {
            onMove.call(this, e);
            return;
        }

        box = (this.noteArm === 'box') ? area(d.from, this.toDoc(e.clientX, e.clientY), this.noteBoard()) : null;

        if (box) {
            this.noteRubber(box);
        }
    };

    proto.onUp = function (e) {
        var d = this.noteDrag, b, p, slack;

        if (!d || (d.id !== e.pointerId)) {
            onUp.call(this, e);
            return;
        }

        delete this.pointers[e.pointerId];
        this.noteRubber(null);
        this.notePlacedAt = Date.now();

        if (e.type === 'pointercancel') {
            return;
        }

        b = this.noteBoard();
        p = this.toDoc(e.clientX, e.clientY);
        slack = 12 / this.view.k;

        // Beside the canvas, or a drag too short for an area: nothing is
        // placed and the next press is awaited.
        if (this.noteArm === 'at') {
            if ((p[0] >= b.x - slack) && (p[1] >= b.y - slack) && (p[0] <= b.x + b.w + slack) && (p[1] <= b.y + b.h + slack)) {
                this.noteAdd({ at: point(p, b) });
            }
        } else if (Math.hypot(e.clientX - d.x, e.clientY - d.y) >= 6) {
            p = area(d.from, p, b);

            if (p) {
                this.noteAdd({ box: p });
            }
        }
    };

    // The frame that follows the drag of an area; null ends the drag.
    proto.noteRubber = function (box) {
        var vr = this.viewRect(), v = this.view, d = this.noteDrag;

        if (!box) {
            if (d && d.el) {
                d.el.remove();
            }

            this.noteDrag = null;
            return;
        }

        if (!d.el) {
            d.el = el('div', { class: 'pgie-noteframe' });
            this.noteUi.marks.appendChild(d.el);
        }

        d.el.style.transform = 'translate(' + ((box[0] - vr.x) * v.k + v.x) + 'px, ' + ((box[1] - vr.y) * v.k + v.y) + 'px)';
        d.el.style.width = (box[2] * v.k) + 'px';
        d.el.style.height = (box[3] * v.k) + 'px';
    };

    // Two presses for two marks are no double click that zooms.
    proto.onDouble = function (e) {
        if (!this.noteArm && (Date.now() - this.notePlacedAt > 500)) {
            onDouble.call(this, e);
        }
    };

    // ---- the editor's own ----

    var stageSize = proto.stageSize, finish = proto.finish;

    // A fitted canvas stands above the notes' bar.
    proto.stageSize = function () {
        var size = stageSize.call(this);

        return this.noteInset ? { w: size.w, h: Math.max(60, Math.min(size.h, this.stage.clientHeight - this.noteInset)) } : size;
    };

    proto.finish = function () {
        if (this.noteSizer) {
            this.noteSizer.disconnect();
        }

        return finish.apply(this, arguments);
    };

    X.icons.notepin = 'M12 21s-6.5-5.8-6.5-11.2a6.5 6.5 0 0 1 13 0C18.5 15.2 12 21 12 21zM12 7v5.6M9.2 9.8h5.6';
    X.icons.notearea = 'M4 8V4h4M16 4h4v4M20 16v4h-4M8 20H4v-4M12 9v6M9 12h6';
    X.icons.notelayers = 'M12 3.5l8.5 4.5-8.5 4.5L3.5 8zM3.5 12.5L12 17M17 14v6M14 17h6';

    Editor.views.push(proto.renderNotes);
    // The first save gives the canvas the file its notes are kept under.
    Editor.keptHooks.push(proto.renderNotes);

    // Escape lets go of what is being placed, then shuts the open box, then
    // takes a sent note's faded mark away.
    Editor.escapes.unshift(function () {
        if (this.noteArm) {
            this.noteRubber(null);
            this.noteArming('');
            return true;
        }

        if (this.noteBox) {
            this.noteClose('escape');
            return true;
        }

        if (this.noteGhost) {
            this.noteFade(null);
            return true;
        }

        return false;
    });

    Editor.inits.push(function () {
        var self = this, menuPlace = this.menuPlace, pressOpens = this.pressOpens;

        // The notes and the last number given, what is being placed (at,
        // box or '') and its drag, the open box.
        this.pins = [];
        this.noteLast = 0;
        this.noteArm = '';
        this.noteDrag = null;
        this.notePlacedAt = 0;
        this.noteBox = null;
        // The sent note shown faded, the scenes and layers the lines sent
        // here stood on (by their id) and the newest line drawn.
        this.noteGhost = null;
        this.noteSent = {};
        this.noteTalkLast = 0;
        // The parts on the stage, the marks by number, the height the bar
        // and what lies under it take, the chips drawn last.
        this.noteUi = null;
        this.noteEls = {};
        this.noteInset = 0;
        this.noteSizer = null;
        this.noteChipKey = '[]';
        // The storage's key and text, and the history they belong to.
        this.noteKeptAs = null;
        this.noteKeptJson = '';
        this.noteHistory = null;

        // The context menu's part is bundled last: a right click or a held
        // finger on a mark is no press on the canvas, and a finger that
        // places a mark opens no menu.
        if (menuPlace) {
            this.menuPlace = function (target) {
                return (self.noteUi && self.noteUi.root.contains(target)) ? null : menuPlace.call(self, target);
            };
            this.pressOpens = function () {
                return !self.noteArm && pressOpens.call(self);
            };
        }
    });
}(window.PgImageEditor.parts));
