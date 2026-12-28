/** The choice between every two scenes on the Scenes tab, each with a little video of what it looks like. */
define([], function () {
    'use strict';

    return function (form) {
        var all = form.querySelector('[data-transitions]'), choices = Array.prototype.slice.call(form.querySelectorAll('[data-join]'));

        function play(video) { video.play().catch(function () {}); }

        function show(choice) {
            var video = choice.closest('.gfs-join').querySelector('video');

            // A cut needs no showing.
            video.hidden = choice.value === 'cut';
            if (video.hidden) {
                video.pause();
            } else {
                video.src = choice.selectedOptions[0].dataset.sample;
                play(video);
            }
        }

        choices.forEach(function (choice) {
            choice.addEventListener('change', function () { show(choice); });
            show(choice);
        });
        if (!all) { return; }
        all.addEventListener('toggle', function () {
            all.querySelectorAll('video').forEach(function (video) { if (all.open) { play(video); } else { video.pause(); } });
        });
        all.addEventListener('click', function (event) {
            var button = event.target.closest('[data-everywhere]'), was;

            if (!button) { return; }
            choices.forEach(function (choice) {
                choice.value = button.dataset.everywhere;
                show(choice);
            });
            form.dispatchEvent(new Event('input', {bubbles: true}));
            was = button.textContent;
            button.textContent = 'Set. Now save.';
            window.setTimeout(function () { button.textContent = was; }, 2500);
        });
    };
});
