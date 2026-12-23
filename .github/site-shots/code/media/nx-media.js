// The YouTube films on /media: a player is put in only when its poster or one of its chapters
// is pressed, so the page itself asks YouTube for nothing. Without this script the chapters are
// plain links to the same second on YouTube.
(function () {
  var host = 'https://www.youtube-nocookie.com';
  var players = [];
  function tell(frame, func, args) {
    if (frame && frame.contentWindow) { frame.contentWindow.postMessage(JSON.stringify({ event: 'command', func: func, args: args || [] }), host); }
  }
  document.querySelectorAll('[data-nx-yt]').forEach(function (box) {
    var id = box.getAttribute('data-nx-yt');
    var section = box.closest('section') || document;
    var player = { frame: null };
    players.push(player);
    function play(second) {
      players.forEach(function (other) { if (other !== player) { tell(other.frame, 'pauseVideo'); } });
      if (player.frame) {
        tell(player.frame, 'seekTo', [second, true]);
        tell(player.frame, 'playVideo');
        return;
      }
      var lang = (document.documentElement.lang || 'en').slice(0, 2).toLowerCase();
      var query = 'autoplay=1&rel=0&playsinline=1&enablejsapi=1&origin=' + encodeURIComponent(location.origin) + '&hl=' + lang;
      // The films are in English: a reader of another language gets the subtitles turned on.
      if (lang !== 'en') { query += '&cc_load_policy=1&cc_lang_pref=' + lang; }
      if (second) { query += '&start=' + second; }
      var frame = document.createElement('iframe');
      var title = section.querySelector('h2');
      frame.title = title ? title.innerText.trim() : 'YouTube';
      frame.allow = 'autoplay; encrypted-media; fullscreen; picture-in-picture';
      frame.allowFullscreen = true;
      frame.referrerPolicy = 'strict-origin-when-cross-origin';
      frame.src = host + '/embed/' + id + '?' + query;
      box.replaceChildren(frame);
      frame.focus({ preventScroll: true });
      player.frame = frame;
    }
    var button = box.querySelector('.nx-fm-play');
    if (button) { button.addEventListener('click', function () { play(0); }); }
    section.querySelectorAll('.nx-fm-chapters a').forEach(function (link) {
      link.addEventListener('click', function (event) {
        if (event.ctrlKey || event.metaKey || event.shiftKey || event.button) { return; }
        event.preventDefault();
        section.querySelectorAll('.nx-fm-chapters a[aria-current]').forEach(function (other) { other.removeAttribute('aria-current'); });
        link.setAttribute('aria-current', 'true');
        play(parseInt((link.getAttribute('href').match(/[?&]t=(\d+)/) || [0, 0])[1], 10) || 0);
        box.scrollIntoView({ block: 'center', behavior: window.matchMedia('(prefers-reduced-motion: reduce)').matches ? 'auto' : 'smooth' });
      });
    });
  });
}());
