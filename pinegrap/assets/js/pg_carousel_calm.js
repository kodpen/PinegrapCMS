/**
 * Pinegrap - Enterprise Website Platform
 *
 * A Bootstrap carousel that plays by itself (data-bs-ride) stands still for
 * a visitor who asks for less motion, and while the keyboard's focus is
 * inside it: the slide holding the focus would be hidden and the focus lost.
 * Its buttons, indicators and swipe move it as before. The page brings this
 * file only when it holds such a carousel (pg_carousel_calm_inject()).
 *
 * Loaded with defer, so it runs before Bootstrap starts its carousels on the
 * window's load event. Plain ES5 and no jQuery.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

(function () {
    'use strict';

    var PLAYS = '[data-bs-ride="carousel"], [data-bs-ride="true"]';
    var motion = window.matchMedia ? window.matchMedia('(prefers-reduced-motion: reduce)') : null;
    var pressed = 0;

    // Without the attribute Bootstrap starts no timer; one already started
    // goes with its instance, and a new one keeps the swipe.
    function still() {
        if (!motion || !motion.matches) return;
        var list = document.querySelectorAll(PLAYS);
        var Carousel = window.bootstrap && window.bootstrap.Carousel;
        for (var i = 0; i < list.length; i++) {
            list[i].removeAttribute('data-bs-ride');
            var playing = Carousel && Carousel.getInstance(list[i]);
            if (playing) {
                playing.dispose();
                new Carousel(list[i], { ride: false });
            }
        }
    }

    // A slide the visitor asked for follows a key, a click or a touch at
    // once; any other is the timer's.
    function press() { pressed = Date.now(); }

    function focusInside(el) {
        var at = document.activeElement;
        if (!at || !el.contains(at)) return false;
        // A mouse press leaves the focus on the button without a ring: such
        // a visitor is not on the keyboard.
        try { return at.matches(':focus-visible'); } catch (e) { return true; }
    }

    function hold(e) {
        var el = e.target;
        if (!el || !el.matches || !el.matches(PLAYS)) return;
        if (Date.now() - pressed > 100 && focusInside(el)) e.preventDefault();
    }

    ['keydown', 'click', 'touchend', 'pointerup'].forEach(function (name) {
        document.addEventListener(name, press, true);
    });
    document.addEventListener('slide.bs.carousel', hold);

    still();
    if (motion) {
        if (motion.addEventListener) motion.addEventListener('change', still);
        else if (motion.addListener) motion.addListener(still);
    }
})();
