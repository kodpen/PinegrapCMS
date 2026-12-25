/**
 * Pinegrap - Enterprise Website Platform
 *
 * Signature capture for signature form fields: drawn on the pad, or a name
 * typed in its place where the field offers it.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

(function () {
    'use strict';

    // Points closer together than this are dropped. A finger on a touch screen
    // reports far more points than the shape needs, and every one of them is
    // stored and sent.
    var MIN_DISTANCE = 1.2;

    // What stands before a typed name in the posted value; the server draws
    // the picture from the name (PG_SIGNATURE_TYPED_PREFIX).
    var TYPED_PREFIX = 'typed:';

    // Strings come from the page: this file is static and cannot call lang().
    function text(pad, key, fallback) {
        var value = pad.getAttribute('data-pg-' + key);

        return (value === null || value === '') ? fallback : value;
    }

    function setup(pad) {
        if (pad.getAttribute('data-pg-signature-ready') === '1') {
            return;
        }

        pad.setAttribute('data-pg-signature-ready', '1');

        var canvas = pad.querySelector('canvas');
        var valueInput = pad.querySelector('[data-pg-signature-value]');
        var strokeInput = pad.querySelector('[data-pg-signature-strokes]');
        var clearButton = pad.querySelector('[data-pg-signature-clear]');
        var status = pad.querySelector('[data-pg-signature-status]');
        var typedBox = pad.querySelector('[data-pg-signature-typed]');
        var nameInput = pad.querySelector('[data-pg-signature-name]');
        var modeButton = pad.querySelector('[data-pg-signature-mode]');

        if (!canvas || !valueInput || !strokeInput) {
            return;
        }

        var context = canvas.getContext('2d');
        var strokes = [];
        var current = null;
        var started = 0;
        var ratio = 1;

        // A pad without the typing controls (a quote's) is only ever drawn on.
        var canType = !!(typedBox && nameInput && modeButton);
        var typing = canType && (valueInput.value.indexOf(TYPED_PREFIX) === 0);

        // The canvas is sized in device pixels and scaled back with CSS, so the
        // line is not a stack of blurred squares on a phone. Redrawing on resize
        // rather than leaving the bitmap alone matters because changing width or
        // height clears a canvas.
        function size() {
            var box = canvas.getBoundingClientRect();

            if ((box.width < 1) || (box.height < 1)) {
                return;
            }

            ratio = window.devicePixelRatio || 1;

            canvas.width = Math.round(box.width * ratio);
            canvas.height = Math.round(box.height * ratio);

            context.setTransform(ratio, 0, 0, ratio, 0, 0);
            context.lineWidth = 2;
            context.lineCap = 'round';
            context.lineJoin = 'round';
            context.strokeStyle = pad.getAttribute('data-pg-ink') || '#111111';

            redraw();
        }

        function redraw() {
            context.clearRect(0, 0, canvas.width, canvas.height);

            for (var i = 0; i < strokes.length; i++) {
                draw(strokes[i]);
            }
        }

        function draw(stroke) {
            if (stroke.length === 0) {
                return;
            }

            // A single tap is a dot, and a dot is a legitimate part of a
            // signature; stroking a zero-length path draws nothing.
            if (stroke.length === 1) {
                context.beginPath();
                context.arc(stroke[0][0], stroke[0][1], context.lineWidth / 2, 0, Math.PI * 2);
                context.fillStyle = context.strokeStyle;
                context.fill();

                return;
            }

            context.beginPath();
            context.moveTo(stroke[0][0], stroke[0][1]);

            for (var i = 1; i < stroke.length; i++) {
                context.lineTo(stroke[i][0], stroke[i][1]);
            }

            context.stroke();
        }

        function position(event) {
            var box = canvas.getBoundingClientRect();

            return [
                Math.round((event.clientX - box.left) * 100) / 100,
                Math.round((event.clientY - box.top) * 100) / 100
            ];
        }

        function begin(event) {
            if (pad.getAttribute('data-pg-signature-locked') === '1') {
                return;
            }

            // Only the primary button, and only a real pointer: a synthetic
            // event is not someone signing.
            if (event.button !== undefined && event.button !== 0) {
                return;
            }

            event.preventDefault();

            if (started === 0) {
                started = Date.now();
            }

            var point = position(event);

            current = [[point[0], point[1], Date.now() - started, pressure(event)]];
            strokes.push(current);

            if (canvas.setPointerCapture && event.pointerId !== undefined) {
                try { canvas.setPointerCapture(event.pointerId); } catch (e) {}
            }

            announce();
        }

        function extend(event) {
            if (!current) {
                return;
            }

            event.preventDefault();

            var point = position(event);
            var last = current[current.length - 1];
            var dx = point[0] - last[0];
            var dy = point[1] - last[1];

            if (((dx * dx) + (dy * dy)) < (MIN_DISTANCE * MIN_DISTANCE)) {
                return;
            }

            current.push([point[0], point[1], Date.now() - started, pressure(event)]);

            context.beginPath();
            context.moveTo(last[0], last[1]);
            context.lineTo(point[0], point[1]);
            context.stroke();
        }

        function finish() {
            if (!current) {
                return;
            }

            if (current.length === 1) {
                draw(current);
            }

            current = null;

            publish();
        }

        // A device without pressure reports a constant 0.5, and 0 for a mouse
        // button that is down. Neither is a reading, so both are stored as 0 and
        // the evidence does not claim a measurement it does not have.
        function pressure(event) {
            var value = event.pressure;

            if (typeof value !== 'number' || value === 0.5 || value === 0) {
                return 0;
            }

            return Math.round(value * 1000) / 1000;
        }

        // The stored image is cropped to the ink. An uncropped pad is mostly
        // empty pixels, and the crop is also what makes the signature usable at
        // a different size later without looking lost in its own box.
        function trimmed() {
            var minX = null, minY = null, maxX = null, maxY = null;

            for (var i = 0; i < strokes.length; i++) {
                for (var j = 0; j < strokes[i].length; j++) {
                    var x = strokes[i][j][0];
                    var y = strokes[i][j][1];

                    if (minX === null || x < minX) { minX = x; }
                    if (maxX === null || x > maxX) { maxX = x; }
                    if (minY === null || y < minY) { minY = y; }
                    if (maxY === null || y > maxY) { maxY = y; }
                }
            }

            if (minX === null) {
                return '';
            }

            var pad2 = 6;
            var left = Math.max(0, Math.floor(minX - pad2));
            var top = Math.max(0, Math.floor(minY - pad2));
            var right = Math.min(canvas.width / ratio, Math.ceil(maxX + pad2));
            var bottom = Math.min(canvas.height / ratio, Math.ceil(maxY + pad2));

            var width = Math.max(1, right - left);
            var height = Math.max(1, bottom - top);

            var out = document.createElement('canvas');
            out.width = Math.round(width * ratio);
            out.height = Math.round(height * ratio);

            var outContext = out.getContext('2d');
            outContext.drawImage(
                canvas,
                Math.round(left * ratio), Math.round(top * ratio),
                out.width, out.height,
                0, 0,
                out.width, out.height
            );

            return out.toDataURL('image/png');
        }

        // The name as the server cleans it, near enough to know whether there is
        // one: composed letters, single spaces, none at the ends.
        function typedName() {
            var name = nameInput.value;

            if (name.normalize) {
                name = name.normalize('NFC');
            }

            return name.replace(/\s+/g, ' ').replace(/^ | $/g, '');
        }

        // Only the way in use is posted; the other keeps what it holds, so going
        // back and forth loses nothing.
        function publish() {
            if (typing) {
                var name = typedName();

                valueInput.value = (name === '') ? '' : TYPED_PREFIX + name;
                strokeInput.value = '';

                announce();

                return;
            }

            valueInput.value = trimmed();
            strokeInput.value = (strokes.length === 0) ? '' : JSON.stringify(strokes);

            announce();
        }

        function announce() {
            if (!status) {
                return;
            }

            // A name the server refused is no signature until it is changed.
            var refused = typing && pad.querySelector('[data-pg-signature-problem]');
            var empty = typing ? (refused || typedName() === '') : (strokes.length === 0);
            var words = empty ? text(pad, 'empty-text', '') : text(pad, 'signed-text', '');

            // Written only when it changes: it is read out by a screen reader,
            // which would otherwise repeat it at every letter typed.
            if (status.textContent !== words) {
                status.textContent = words;
            }
        }

        function showMode() {
            canvas.style.display = typing ? 'none' : 'block';
            typedBox.style.display = typing ? 'block' : 'none';
            modeButton.textContent = typing ? text(pad, 'draw-text', '') : text(pad, 'type-text', '');
        }

        // The refusal the server printed is about the name it was sent.
        function forgetProblem() {
            var problem = pad.querySelector('[data-pg-signature-problem]');

            if (problem) {
                problem.parentNode.removeChild(problem);
                nameInput.removeAttribute('aria-invalid');
            }
        }

        function clear() {
            if (typing) {
                nameInput.value = '';
                forgetProblem();
                publish();
                nameInput.focus();

                return;
            }

            strokes = [];
            current = null;
            started = 0;

            redraw();
            publish();
        }

        canvas.addEventListener('pointerdown', begin);
        canvas.addEventListener('pointermove', extend);
        canvas.addEventListener('pointerup', finish);
        canvas.addEventListener('pointercancel', finish);
        canvas.addEventListener('pointerleave', finish);

        if (clearButton) {
            clearButton.addEventListener('click', function (event) {
                event.preventDefault();
                clear();
            });
        }

        if (canType) {
            modeButton.style.display = '';

            modeButton.addEventListener('click', function (event) {
                event.preventDefault();

                typing = !typing;

                showMode();
                size();
                publish();

                if (typing) {
                    nameInput.focus();
                }
            });

            nameInput.addEventListener('input', function () {
                forgetProblem();
                publish();
            });

            // A browser that fills the box in on its own may only say so here.
            nameInput.addEventListener('change', publish);
        }

        // The pad keeps its size from the layout, and the layout can change after
        // load (a font arriving, a panel opening). Sizing once on load leaves the
        // bitmap and the box disagreeing, which reads as the line being offset
        // from the pointer.
        if (window.ResizeObserver) {
            new ResizeObserver(size).observe(canvas);
        } else {
            window.addEventListener('resize', size);
        }

        // A form that comes back with another field's error must come back with
        // the signature too. The drawing is rebuilt from the strokes rather than
        // from the image, so the evidence and the picture stay the same object.
        if (strokeInput.value !== '') {
            try {
                var restored = JSON.parse(strokeInput.value);

                if (Object.prototype.toString.call(restored) === '[object Array]') {
                    strokes = restored;
                }
            } catch (e) {}
        }

        // The strokes are the evidence, but a redisplay may only have the image
        // left. Drawing it back keeps the pad honest: the hidden input still holds
        // a signature, so the pad must not look empty.
        if ((strokes.length === 0) && (valueInput.value.indexOf('data:image/png') === 0)) {
            var restoredImage = new Image();

            restoredImage.onload = function () {
                context.drawImage(restoredImage, 0, 0, restoredImage.width / ratio, restoredImage.height / ratio);

                if (status) {
                    status.textContent = text(pad, 'signed-text', '');
                }
            };

            restoredImage.src = valueInput.value;
        }

        size();
        announce();
    }

    function setupAll() {
        var pads = document.querySelectorAll('[data-pg-signature]');

        for (var i = 0; i < pads.length; i++) {
            setup(pads[i]);
        }
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', setupAll);
    } else {
        setupAll();
    }

    window.pgSignatureSetup = setupAll;
})();
