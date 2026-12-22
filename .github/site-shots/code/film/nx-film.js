// Home "Film": the video is asked for only when the poster is pressed. An upright phone gets
// the tall cut, because the captions of the wide one are too small to read there.
(function () {
  var box = document.querySelector('[data-nx-film]');
  if (!box) { return; }
  var button = box.querySelector('.nx-fm-play');
  if (!button) { return; }
  button.addEventListener('click', function () {
    var tall = window.matchMedia('(max-width: 575.98px) and (orientation: portrait)').matches;
    var name = '/pinegrap-film' + (tall ? '-tall' : '');
    var video = document.createElement('video');
    video.controls = true;
    video.playsInline = true;
    video.preload = 'auto';
    var title = document.querySelector('#film h2');
    if (title) { video.setAttribute('aria-label', title.innerText.trim()); }
    var sources = [[name + '.mp4', 'video/mp4; codecs="avc1.640029, mp4a.40.2"']];
    if (!tall) { sources.unshift([name + '-av1.mp4', 'video/mp4; codecs="av01.0.09M.08, mp4a.40.2"']); }
    sources.forEach(function (s) {
      var source = document.createElement('source');
      source.src = s[0];
      source.type = s[1];
      video.appendChild(source);
    });
    box.classList.toggle('is-tall', tall);
    box.replaceChildren(video);
    video.focus({ preventScroll: true });
    if (tall) { box.scrollIntoView({ block: 'center' }); }
    var start = video.play();
    if (start) { start.catch(function () {}); }
  });
}());
