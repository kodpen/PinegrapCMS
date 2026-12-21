/* Nothing runs where nobody is looking: a section out of sight gets .nx-off
   (styles-latest.css, block nx:perf, pauses its animations) and the logo
   videos stop until they are on screen again. */
(function () {
  'use strict';
  if (!('IntersectionObserver' in window)) { return; }
  var rest = new IntersectionObserver(function (entries) {
    entries.forEach(function (e) { e.target.classList.toggle('nx-off', !e.isIntersecting); });
  }, { rootMargin: '120px 0px' });
  Array.prototype.forEach.call(document.querySelectorAll('main section, footer'), function (s) {
    if (!s.parentNode.closest('section')) { rest.observe(s); }
  });
  var clips = document.querySelectorAll('video[data-pg-logo-video]');
  if (!clips.length || (window.matchMedia && matchMedia('(prefers-reduced-motion: reduce)').matches)) { return; }
  var watch = new IntersectionObserver(function (entries) {
    entries.forEach(function (e) {
      var v = e.target;
      if (!e.isIntersecting) { v.pause(); return; }
      var p = v.play(); if (p && p.catch) { p.catch(function () {}); }
    });
  });
  Array.prototype.forEach.call(clips, function (v) { watch.observe(v); });
})();
