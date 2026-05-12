(function () {
    'use strict';

    var currentPlayer = null;
    var currentModuleId = null;
    var youtubeApiCallbacks = [];
    var youtubeApiLoading = false;

    function getById(id) {
        return document.getElementById(id);
    }

    function encodeUploadPath(file) {
        return String(file || '')
            .split('/')
            .filter(Boolean)
            .map(encodeURIComponent)
            .join('/');
    }

    function removeBackdrops() {
        document.querySelectorAll('.modal-backdrop, #videoModalFallbackBackdrop').forEach(function (backdrop) {
            backdrop.remove();
        });
    }

    function createBackdrop() {
        removeBackdrops();

        var backdrop = document.createElement('div');
        backdrop.id = 'videoModalFallbackBackdrop';
        backdrop.className = 'modal-backdrop fade show';
        backdrop.style.zIndex = '19990';
        backdrop.addEventListener('click', window.closeVideoModal);
        document.body.appendChild(backdrop);
    }

    function ensureVideoModal() {
        var modal = getById('videoModal');
        var container = getById('videoPlayerContainer');

        if (modal && container) {
            return { modal: modal, container: container };
        }

        modal = document.createElement('div');
        modal.className = 'modal fade';
        modal.id = 'videoModal';
        modal.tabIndex = -1;
        modal.innerHTML =
            '<div class="modal-dialog modal-xl modal-dialog-centered">'
            + '<div class="modal-content bg-black border-0" style="border-radius:16px;">'
            + '<div class="modal-header border-0 pb-1">'
            + '<span class="text-white fw-bold fs-6"><i class="bi bi-play-circle me-2"></i>Lecture</span>'
            + '<button type="button" class="btn-close btn-close-white" id="videoModalClose" aria-label="Fermer"></button>'
            + '</div>'
            + '<div class="modal-body p-0" id="videoPlayerContainer"></div>'
            + '</div>'
            + '</div>';

        document.body.appendChild(modal);
        container = getById('videoPlayerContainer');
        bindCloseButton();

        return { modal: modal, container: container };
    }

    function bindCloseButton() {
        var closeButton = getById('videoModalClose');
        if (!closeButton || closeButton.dataset.boundVideoClose === '1') return;

        closeButton.dataset.boundVideoClose = '1';
        closeButton.addEventListener('click', function (event) {
            event.preventDefault();
            window.closeVideoModal();
        });
    }

    function showVideoModal(modal) {
        createBackdrop();
        modal.style.display = 'block';
        modal.style.zIndex = '20000';
        modal.classList.add('show');
        modal.removeAttribute('aria-hidden');
        modal.setAttribute('aria-modal', 'true');
        document.body.classList.add('modal-open');
        document.body.style.overflow = 'hidden';
    }

    function loadYouTubeApi(callback) {
        if (window.YT && window.YT.Player) {
            callback();
            return;
        }

        youtubeApiCallbacks.push(callback);

        if (youtubeApiLoading) return;
        youtubeApiLoading = true;

        var previousReady = window.onYouTubeIframeAPIReady;
        window.onYouTubeIframeAPIReady = function () {
            if (typeof previousReady === 'function') previousReady();

            var callbacks = youtubeApiCallbacks.slice();
            youtubeApiCallbacks = [];
            callbacks.forEach(function (cb) { cb(); });
        };

        var script = document.createElement('script');
        script.src = 'https://www.youtube.com/iframe_api';
        script.async = true;
        document.head.appendChild(script);
    }

    function getCsrfToken() {
        var meta = document.querySelector('meta[name="csrf-token"]');
        return meta ? meta.getAttribute('content') : '';
    }

    function getFinishUrl() {
        var meta = document.querySelector('meta[name="video-finish-url"]');
        return meta ? meta.getAttribute('content') : window.location.pathname + window.location.search;
    }

    function unlockCompleteButton(moduleId) {
        if (!moduleId) return;

        document.querySelectorAll('[data-complete-module-id="' + moduleId + '"]').forEach(function (button) {
            button.disabled = false;
            button.innerHTML = '<i class="bi bi-check-circle-fill"></i>Marquer terminé';
        });

        document.querySelectorAll('[data-watch-hint="' + moduleId + '"]').forEach(function (hint) {
            hint.classList.add('ready');
            hint.innerHTML = '<i class="bi bi-check-circle-fill me-1"></i>Vidéo terminée, vous pouvez valider le module';
        });
    }

    function markModuleWatched(moduleId) {
        if (!moduleId) return;

        unlockCompleteButton(moduleId);

        var body = new URLSearchParams();
        body.set('action', 'video_finished');
        body.set('module_id', moduleId);
        body.set('csrf_token', getCsrfToken());

        fetch(getFinishUrl(), {
            method: 'POST',
            credentials: 'same-origin',
            headers: {
                'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8',
                'Accept': 'application/json',
                'X-Requested-With': 'XMLHttpRequest'
            },
            body: body.toString()
        }).catch(function () {
            // Le bouton est débloqué côté interface; le serveur refusera si l'état n'a pas été reçu.
        });
    }

    function destroyCurrentPlayer() {
        if (currentPlayer && typeof currentPlayer.destroy === 'function') {
            try { currentPlayer.destroy(); } catch (e) {}
        }
        currentPlayer = null;
        currentModuleId = null;
    }

    window.toggleSidebar = function () {
        var sidebar = getById('sidebar');
        if (sidebar) sidebar.classList.toggle('show');
    };

    window.stopVideo = function () {
        destroyCurrentPlayer();
        var container = getById('videoPlayerContainer');
        if (container) container.innerHTML = '';
    };

    window.closeVideoModal = function () {
        var modal = getById('videoModal');
        if (modal) {
            modal.classList.remove('show');
            modal.style.display = 'none';
            modal.style.zIndex = '';
            modal.setAttribute('aria-hidden', 'true');
            modal.removeAttribute('aria-modal');
        }

        document.body.classList.remove('modal-open');
        document.body.style.overflow = '';
        document.body.style.paddingRight = '';
        removeBackdrops();
        window.stopVideo();
    };

    window.openVideo = function (type, ytId, fichier, moduleId) {
        var player = ensureVideoModal();
        if (!player || !player.container || !player.modal) return false;

        var container = player.container;
        var modal = player.modal;

        destroyCurrentPlayer();
        currentModuleId = moduleId || null;
        container.innerHTML = '';

        if (type === 'youtube') {
            if (!/^[a-zA-Z0-9_-]{11}$/.test(ytId || '')) {
                container.innerHTML = '<div class="p-4 text-white">Video YouTube indisponible.</div>';
            } else {
                var iframe = document.createElement('iframe');
                iframe.id = 'moduleVideoIframe';
                iframe.src = 'https://www.youtube.com/embed/' + encodeURIComponent(ytId)
                    + '?autoplay=1&rel=0&modestbranding=1&playsinline=1&enablejsapi=1&origin='
                    + encodeURIComponent(window.location.origin);
                iframe.style.cssText = 'width:100%;aspect-ratio:16/9;display:block;border:0;';
                iframe.allowFullscreen = true;
                iframe.setAttribute('allow', 'autoplay; fullscreen; encrypted-media; picture-in-picture');
                container.appendChild(iframe);

                loadYouTubeApi(function () {
                    currentPlayer = new YT.Player('moduleVideoIframe', {
                        events: {
                            onStateChange: function (event) {
                                if (event.data === YT.PlayerState.ENDED) {
                                    markModuleWatched(currentModuleId);
                                }
                            }
                        }
                    });
                });
            }
        } else if (type === 'upload') {
            var filePath = encodeUploadPath(fichier);
            if (!filePath) return false;

            var video = document.createElement('video');
            video.src = '/daniel/project/uploads/' + filePath;
            video.controls = true;
            video.autoplay = true;
            video.style.cssText = 'width:100%;background:#000;display:block;max-height:80vh;';
            video.addEventListener('ended', function () {
                markModuleWatched(currentModuleId);
            });
            container.appendChild(video);
        } else {
            return false;
        }

        showVideoModal(modal);
        return false;
    };

    function playFromCover(cover) {
        return window.openVideo(
            cover.getAttribute('data-video-type'),
            cover.getAttribute('data-video-id') || '',
            cover.getAttribute('data-video-file') || '',
            cover.getAttribute('data-module-id') || ''
        );
    }

    function bindModuleVideoPlayer() {
        document.addEventListener('click', function (event) {
            var cover = event.target.closest('.js-open-video');
            if (!cover) return;

            event.preventDefault();
            if (cover.disabled || cover.closest('.module-card.locked')) return;
            playFromCover(cover);
        });

        document.addEventListener('keydown', function (event) {
            if (event.key === 'Escape') {
                window.closeVideoModal();
                return;
            }

            var cover = event.target.closest('.js-open-video');
            if (!cover || (event.key !== 'Enter' && event.key !== ' ')) return;

            event.preventDefault();
            if (cover.disabled || cover.closest('.module-card.locked')) return;
            playFromCover(cover);
        });

        bindCloseButton();

        var fill = getById('mainProgressFill');
        if (fill) {
            var target = fill.style.width;
            fill.style.width = '0%';
            setTimeout(function () { fill.style.width = target; }, 200);
        }
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', bindModuleVideoPlayer);
    } else {
        bindModuleVideoPlayer();
    }
})();
