/* nx:winter  Winter look: a knit hat on the header logo of every page; on the homepage also light
   snowfall and snow on the hero cards. Runs only from 1 Dec to 28 Feb, so it turns itself off in March. */
(function () {
  var now = new Date(), m = now.getMonth();
  if (!(m === 11 || m === 0 || m === 1)) return;
  var root = document.documentElement;
  root.classList.add('nx-winter');

  // Knit hat on the header logo.
  var logo = document.querySelector('.pg-header .pg-logo');
  if (logo && !logo.querySelector('.nx-w-hat')) {
    logo.insertAdjacentHTML('afterbegin',
      '<svg class="nx-w-hat" viewBox="0 0 40 34" aria-hidden="true" focusable="false">' +
      '<path d="M5 25 C5 12 12 5 21 5 C30 5 36 12 36 25 Z" fill="#7c3aed"/>' +
      '<path d="M12 9 C11 14 11 20 12 25 M20 6 C19 12 19 19 20 25 M28 8 C29 13 29 19 28 25" stroke="#5b21b6" stroke-width="1.6" fill="none" stroke-linecap="round"/>' +
      '<rect x="2.5" y="22.5" width="36" height="8" rx="4" fill="#f4f7fc"/>' +
      '<path d="M7 24.5v4 M11 24.5v4 M15 24.5v4 M19 24.5v4 M23 24.5v4 M27 24.5v4 M31 24.5v4 M35 24.5v4" stroke="#d5dceb" stroke-width="1.3" stroke-linecap="round"/>' +
      '<circle cx="21" cy="5" r="4.6" fill="#f4f7fc"/><circle cx="19.6" cy="3.8" r="1.4" fill="#fff"/>' +
      '</svg>');
  }

  // The rest is for the homepage only.
  var hero = document.querySelector('main #hero.ph-hero');
  if (!hero) return;

  // Snow lying on the floating hero cards.
  document.querySelectorAll('.nx-float .nx-card').forEach(function (c) {
    if (!c.querySelector('.nx-w-cap')) c.insertAdjacentHTML('afterbegin', '<span class="nx-w-cap" aria-hidden="true"></span>');
  });

  // Snowfall, over the hero only: it stops and leaves the page once the hero is scrolled past.
  if (window.matchMedia && matchMedia('(prefers-reduced-motion: reduce)').matches) return;
  if (!('IntersectionObserver' in window)) return;
  var cv = document.createElement('canvas');
  cv.id = 'nx-snow'; cv.setAttribute('aria-hidden', 'true');
  document.body.appendChild(cv);
  var ctx = cv.getContext('2d'), W = 0, H = 0, dpr = 1, flakes = [], on = false, asked = false, last = 0;
  var STEP = 1000 / 30;   // 30 frames a second is plenty for snow
  function size() {
    dpr = Math.min(window.devicePixelRatio || 1, 1.5);
    W = window.innerWidth; H = window.innerHeight;
    cv.width = Math.round(W * dpr); cv.height = Math.round(H * dpr);
    ctx.setTransform(dpr, 0, 0, dpr, 0, 0);
    var want = Math.round(Math.min(70, Math.max(24, W * H / 20000)));
    while (flakes.length < want) flakes.push(make(true));
    flakes.length = want;
  }
  function make(any) {
    var r = Math.random() * 1.9 + .7;
    return { x: Math.random() * W, y: any ? Math.random() * H : -6, r: r,
      v: .25 + r * .22 + Math.random() * .2, a: Math.random() * 6.28, s: .004 + Math.random() * .01,
      o: .35 + Math.random() * .5 };
  }
  function tick(now) {
    asked = false;
    if (!on || document.hidden) return;
    ask();
    if (now - last < STEP - 2) return;
    // k: how many 60ths of a second went by, so the fall is as fast on a 144 Hz screen.
    var k = Math.min(4, (now - last) / 16.67); last = now;
    ctx.clearRect(0, 0, W, H);
    ctx.fillStyle = root.getAttribute('data-bs-theme') === 'light' ? 'rgb(120,138,178)' : '#fff';
    var dim = ctx.fillStyle === '#ffffff' ? 1 : .7;
    for (var i = 0; i < flakes.length; i++) {
      var f = flakes[i];
      f.y += f.v * k; f.a += f.s * k; f.x += Math.sin(f.a) * .35 * k;
      if (f.y > H + 6 || f.x < -10 || f.x > W + 10) { flakes[i] = make(false); continue; }
      ctx.globalAlpha = f.o * dim;
      ctx.beginPath(); ctx.arc(f.x, f.y, f.r, 0, 6.2832); ctx.fill();
    }
    ctx.globalAlpha = 1;
  }
  function ask() { if (!asked) { asked = true; requestAnimationFrame(tick); } }
  size();
  window.addEventListener('resize', size);
  document.addEventListener('visibilitychange', ask);
  new IntersectionObserver(function (es) {
    on = es[es.length - 1].isIntersecting;
    cv.classList.toggle('is-on', on);
    ask();
  }, { rootMargin: '0px 0px -45% 0px' }).observe(hero);
})();
