(function () {
    'use strict';

    let finished = false;
    const safetyTimer = window.setTimeout(reveal, 8000);

    function reveal() {
        if (finished) return;
        if (!document.body) {
            document.addEventListener('DOMContentLoaded', reveal, { once: true });
            return;
        }
        const splash = document.getElementById('blifePageSplash');
        if (!splash) {
            finished = true;
            window.clearTimeout(safetyTimer);
            document.body.classList.remove('blife-page-splash-pending');
            document.dispatchEvent(new Event('blife-page-ready'));
            return;
        }

        finished = true;
        window.clearTimeout(safetyTimer);
        document.body.classList.remove('blife-page-splash-pending');
        splash.classList.add('is-leaving');

        let removed = false;
        function removeSplash() {
            if (removed) return;
            removed = true;
            splash.remove();
            document.dispatchEvent(new Event('blife-page-ready'));
        }

        if (window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches) {
            removeSplash();
        } else {
            splash.addEventListener('transitionend', function (event) {
                if (event.target === splash && event.propertyName === 'opacity') removeSplash();
            }, { once: true });
            window.setTimeout(removeSplash, 400);
        }
    }

    function revealWhenReady() {
        const splash = document.getElementById('blifePageSplash');
        const entrance = splash && typeof splash.getAnimations === 'function'
            ? splash.getAnimations().find(function (animation) {
                return animation.animationName === 'blife-page-splash-enter';
            })
            : null;
        if (entrance && entrance.playState !== 'finished') {
            entrance.finished.then(reveal, reveal);
        } else {
            reveal();
        }
    }

    if (document.readyState === 'complete') revealWhenReady();
    else window.addEventListener('load', revealWhenReady, { once: true });
    window.addEventListener('pageshow', function (event) {
        if (event.persisted) reveal();
    });
})();
