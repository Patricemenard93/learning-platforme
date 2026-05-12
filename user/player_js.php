<?php
header('Content-Type: application/javascript; charset=utf-8');
header('Cache-Control: public, max-age=3600');
?>
window.toggleSidebar = function () {
    var s = document.getElementById('sidebar');
    if (s) s.classList.toggle('show');
};

window.stopVideo = function () {
    var c = document.getElementById('videoPlayerContainer');
    if (c) c.innerHTML = '';
};

window.openVideo = function (type, ytId, fichier) {
    var c     = document.getElementById('videoPlayerContainer');
    var modal = document.getElementById('videoModal');
    if (!c || !modal) return;

    if (type === 'youtube') {
        c.innerHTML =
            '<iframe src="https://www.youtube.com/embed/' + ytId
            + '?autoplay=1&rel=0&modestbranding=1"'
            + ' style="width:100%;aspect-ratio:16/9;display:block;border:0;"'
            + ' allowfullscreen'
            + ' allow="autoplay; fullscreen; encrypted-media; picture-in-picture">'
            + '</iframe>';
    } else {
        c.innerHTML =
            '<video src="/daniel/project/uploads/' + fichier
            + '" controls autoplay'
            + ' style="width:100%;background:#000;display:block;max-height:80vh;"></video>';
    }

    bootstrap.Modal.getOrCreateInstance(modal).show();
};

var _vModal = document.getElementById('videoModal');
if (_vModal) {
    _vModal.addEventListener('hidden.bs.modal', window.stopVideo);
}

var _fill = document.getElementById('mainProgressFill');
if (_fill) {
    var _target = _fill.style.width;
    _fill.style.width = '0%';
    setTimeout(function () { _fill.style.width = _target; }, 200);
}
