/**
 * Follows work that can take all night. It asks for the page in the background and puts what is new into the one that is open,
 * without ever loading it again. One look that fails is not the end of it.
 */
define([], function () {
    'use strict';

    return function (opened) {
        var page = document.querySelector('.gfs');

        function put(fresh, selector) {
            var old = page.querySelector(selector), now = fresh.querySelector(selector);

            if (old && now) { old.replaceWith(document.importNode(now, true)); }
        }

        function made(where) {
            var list = where.querySelector('#gfs_clips');

            return list ? list.dataset.made : '';
        }

        function say(text) {
            var note = page.querySelector('.gfs-checking');

            if (note) { note.textContent = text; }
        }

        function take(html) {
            var fresh = new DOMParser().parseFromString(html, 'text/html').querySelector('.gfs'), tab;

            if (!fresh) {
                say('You have been signed out. The work carries on. Sign in again to follow it.');
                return true;
            }
            if (fresh.dataset.stage === page.dataset.stage) {
                put(fresh, '#gfs_standing');
                // Left alone unless something new is made, as one may be playing.
                if (made(page) !== made(fresh)) { put(fresh, '#gfs_clips'); }
                return true;
            }
            tab = page.querySelector('[data-tab][aria-selected=true]').dataset.tab;
            put(fresh, '.gfs-steps');
            put(fresh, '[data-panel=Video]');
            put(fresh, '[data-panel=Mixer]');
            put(fresh, '[data-panel=Ending]');
            put(fresh, '#gfs_above');
            page.dataset.stage = fresh.dataset.stage;
            opened(tab);
            return fresh.dataset.stage !== '';
        }

        function look() {
            var standing = page.querySelector('#gfs_standing');

            window.setTimeout(function () {
                fetch(window.location.href.split('#')[0], {credentials: 'same-origin', cache: 'no-store'}).then(function (answer) {
                    if (!answer.ok) { throw new Error(answer.status); }
                    return answer.text();
                }).then(take).catch(function () {
                    say('The site did not answer just now. Still trying.');
                    return true;
                }).then(function (more) { if (more) { look(); } });
            }, (standing ? Number(standing.dataset.again) : 15) * 1000);
        }

        look();
    };
});
