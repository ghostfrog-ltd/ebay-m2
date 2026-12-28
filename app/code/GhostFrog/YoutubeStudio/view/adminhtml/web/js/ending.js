/**
 * Shows the black screen after the story with the words as they are typed. The renderer draws the real one with the same sizes, in
 * renderer/ghostfrog_renderer/ending.py. Change one and the other must change too. How long it stays is worked out as in
 * Model/Rendering/Ending.php.
 */
define([], function () {
    'use strict';

    var BLACK = 300, FADE = 600, running = null;

    function reading(text) {
        var words = text.split(/\s+/).filter(Boolean).length;

        return Math.min(20, Math.max(4, Math.round((words / 4 + 1.5) * 2) / 2));
    }

    return function () {
        var desk = document.querySelector('.gfs-ending'), box, seconds, words, count;

        if (!desk || desk.dataset.on) { return; }
        desk.dataset.on = '1';
        box = desk.querySelector('[data-ending]');
        seconds = desk.querySelector('[data-ending-seconds]');
        words = desk.querySelector('[data-ending-words]');
        count = desk.querySelector('[data-ending-count]');

        function show() {
            var text = box.value.trim(), many = text.split(/\s+/).filter(Boolean).length;

            if (running) { running.cancel(); running = null; }
            words.textContent = text.split(/\r?\n/).map(function (line) { return line.trim(); }).join('\n').replace(/\n{3,}/g, '\n\n');
            seconds.placeholder = reading(text);
            count.textContent = many === 0 ? 'Empty: the video ends on a plain black screen.' : many + (many === 1 ? ' word' : ' words') + (many > 25 ? '. Under 25 is better, as people swipe away.' : '');
        }

        box.addEventListener('input', show);
        desk.querySelector('[data-ending-play]').addEventListener('click', function () {
            var lasts = 1000 * Math.min(20, Math.max(2, Number(seconds.value) || reading(box.value.trim())));

            show();
            running = words.animate([{opacity: 0, offset: 0}, {opacity: 0, offset: BLACK / lasts}, {opacity: 1, offset: (BLACK + FADE) / lasts},
                {opacity: 1, offset: 1 - (BLACK + FADE) / lasts}, {opacity: 0, offset: 1 - BLACK / lasts}, {opacity: 0, offset: 1}], lasts);
        });
        show();
    };
});
