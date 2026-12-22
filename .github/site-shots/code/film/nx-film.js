// Home "Film": the video is asked for only when the poster is pressed.
(function () {
  var box = document.querySelector('[data-nx-film]');
  if (!box) { return; }
  var button = box.querySelector('.nx-fm-play');
  button.addEventListener('click', function () {
    var video = document.createElement('video');
    video.controls = true;
    video.playsInline = true;
    video.preload = 'auto';
    video.setAttribute('aria-label', 'Pinegrap film');
    [['/pinegrap-film-av1.mp4', 'video/mp4; codecs="av01.0.09M.08, mp4a.40.2"'], ['/pinegrap-film.mp4', 'video/mp4; codecs="avc1.64002a, mp4a.40.2"']].forEach(function (s) {
      var source = document.createElement('source');
      source.src = s[0];
      source.type = s[1];
      video.appendChild(source);
    });
    box.replaceChildren(video);
    video.focus();
    var start = video.play();
    if (start) { start.catch(function () {}); }
  });
}());
