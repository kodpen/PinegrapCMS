/**
 * Pinegrap - Enterprise Website Platform
 *
 * A piece the assistant made in the person's talk that the server leaves
 * to a browser (window.pgAssistantPieces, used by pg_assistant_talk.js in
 * the same bundle): a picture it could not draw, or a video where the host
 * has no ffmpeg. This tab draws one while the talk is open, off screen,
 * with the Artifact Canvas's own renderer, and posts it once.
 *
 * - take(offered): the pieces the talk's poll (assistant_talk_sync) says
 *   this tab may take. One at a time: it is opened (action
 *   assistant_talk_piece), the Artifact Canvas's scripts are loaded, then a
 *   picture is painted as the Save draws an artboard and posted back to
 *   the same action; a video is made by the Save animation's renderer
 *   (PgImageEditor.parts.makePiece()) and sent as action talk_piece.
 * - drawing(): what the next poll says of it: the piece, the frames done,
 *   or the failure's message once. The poll is the talk's own; this file
 *   asks nothing by itself while no piece waits.
 *
 * A tab closed mid-drawing says nothing more; its hold on the piece ends on
 * the server and another tab takes it from its first frame.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */
(function () {
    "use strict";

    // The piece this tab draws: id, done (frames), failed (a message).
    var busy = null;
    // A piece is tried once in a page view.
    var tried = {};

    function send(request) {
        request.token = (typeof software_token !== "undefined") ? software_token : "";

        return $.ajax({
            contentType: "application/json",
            url: "api.php",
            data: JSON.stringify(request),
            type: "POST",
            dataType: "json"
        });
    }

    // The Artifact Canvas's scripts, with the configuration the open
    // answer brought where this screen printed no loader.
    function editor(config) {
        if (window.PgImageEditor) {
            return Promise.resolve(window.PgImageEditor);
        }
        if (window.pgImageEditor && typeof window.pgImageEditor.load === "function") {
            return window.pgImageEditor.load();
        }
        if (!config || !config.scripts) {
            return Promise.reject(new Error(""));
        }

        window.pgImageEditorConfig = window.pgImageEditorConfig || config;

        return new Promise(function (resolve, reject) {
            var link = document.createElement("link");
            var i = 0;

            link.rel = "stylesheet";
            link.href = config.style;
            document.head.appendChild(link);
            (function next() {
                if (i >= config.scripts.length) {
                    resolve(window.PgImageEditor);
                    return;
                }
                var s = document.createElement("script");
                s.src = config.scripts[i++];
                s.onload = next;
                s.onerror = function () {
                    reject(new Error(""));
                };
                document.head.appendChild(s);
            })();
        });
    }

    // A picture as the Save draws an artboard: a painter on the editor's
    // prototype with no stage, as the Studio draws one (designer_ai.js).
    function paint(parts, doc) {
        var opened = parts.M.canvasOpenDoc(doc);

        if (!opened) {
            return Promise.resolve(null);
        }

        var painter = Object.create(parts.Editor.prototype);
        painter.doc = opened;
        painter.pictures = {};
        painter.textFonts = {};
        painter.dataReads = {};
        painter.dataAsked = {};
        painter.dataBareDraw = true;
        painter.layersDirty = true;
        painter.renderView = function () { /* no stage to draw */ };

        return painter.layersReady().then(function () {
            return painter.drawArtboard();
        });
    }

    function draw(piece) {
        return editor(piece.editor).then(function (E) {
            var parts = E && E.parts;

            if (!parts) {
                throw new Error("");
            }

            if (piece.kind === "picture") {
                return paint(parts, piece.doc).then(function (picture) {
                    if (!picture) {
                        throw new Error("");
                    }

                    return send({action: "assistant_talk_piece", piece: piece.id, picture: picture}).then(function (answer) {
                        if (!answer || answer.status !== "success") {
                            throw new Error((answer && answer.message) || "");
                        }
                    });
                });
            }

            return parts.makePiece(piece.doc, piece.set, {action: "talk_piece", piece: piece.id}, piece.file_id, piece.name, {
                progress: function (stage, done) {
                    if (busy && stage === "frames") {
                        busy.done = done;
                    }
                }
            }).then(function (answer) {
                if (!answer || answer.status !== "success") {
                    throw new Error((answer && answer.message) || "");
                }
            });
        });
    }

    function take(offered) {
        var next = null;

        if (busy || !offered || !offered.length || (typeof Promise === "undefined")) {
            return;
        }

        offered.forEach(function (piece) {
            if (!next && !tried[piece.id]) {
                next = piece;
            }
        });

        if (!next) {
            return;
        }

        tried[next.id] = true;
        busy = {id: next.id, done: 0, failed: ""};

        var mine = busy;

        send({action: "assistant_talk_piece", piece: next.id}).then(function (answer) {
            var piece = (answer && answer.status === "success" && answer.data) ? answer.data.piece : null;

            if (!piece) {
                busy = null;
                return null;
            }

            return draw(piece).then(function () {
                busy = null;
            }, function (error) {
                mine.failed = (error && error.message) || "-";
            });
        }, function () {
            busy = null;
        });
    }

    // The tab's word for the next poll; a failure is said once.
    function drawing() {
        if (!busy) {
            return null;
        }

        var word = {piece: busy.id, done: busy.done};

        if (busy.failed) {
            word.failed = busy.failed;
            busy = null;
        }

        return word;
    }

    window.pgAssistantPieces = {take: take, drawing: drawing};
})();
