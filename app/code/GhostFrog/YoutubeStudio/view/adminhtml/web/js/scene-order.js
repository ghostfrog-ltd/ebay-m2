/** The strip of pictures on the Scenes tab: drag one to move its scene, click one to go to it. */
define(['jquery', 'jquery/ui-modules/widgets/sortable'], function ($) {
    'use strict';

    return function (strip) {
        var rows = strip.parentNode.querySelector('.gfs-rows'), said = strip.parentNode.querySelector('[data-ordered]'), saving = Promise.resolve(),
            order = function () { return Array.prototype.map.call(strip.children, function (item) { return item.dataset.id; }); }, kept = order();

        /** Puts the scenes below, and every number, in the order of the strip. */
        function follow() {
            Array.prototype.forEach.call(strip.children, function (item, n) {
                var row = rows.querySelector('[data-scene-id="' + item.dataset.id + '"]');

                item.querySelector('b').textContent = n + 1;
                row.querySelector('[data-number]').textContent = 'Scene ' + (n + 1);
                rows.appendChild(row);
            });
        }

        function save() {
            var wanted = order(), form = new FormData();

            if (wanted.join() === kept.join()) { return; }
            follow();
            said.textContent = 'Saving';
            form.append('form_key', document.querySelector('.gfs-form [name=form_key]').value);
            form.append('order', wanted.join());
            // One after another, so the last order dragged is the one that is kept.
            saving = saving.then(function () {
                return fetch(strip.dataset.order, {method: 'POST', body: form, headers: {'X-Requested-With': 'XMLHttpRequest'}});
            }).then(function (reply) { return reply.json(); }).then(function (answer) {
                if (!answer.saved) { throw new Error(answer.error || answer.message); }
                kept = wanted;
                said.textContent = 'Saved';
            }).catch(function (error) {
                kept.forEach(function (id) { strip.appendChild(strip.querySelector('[data-id="' + id + '"]')); });
                follow();
                said.textContent = 'Not moved: ' + (error.message || 'you may have been signed out');
            });
        }

        $(strip).on('click', 'button', function () {
            rows.querySelector('[data-scene-id="' + this.parentNode.dataset.id + '"]').scrollIntoView({behavior: 'smooth', block: 'center'});
        });
        if (strip.dataset.order) {
            $(strip).sortable({items: '> li', cancel: '', distance: 6, tolerance: 'pointer', placeholder: 'gfs-gap', forcePlaceholderSize: true, stop: save});
        }
    };
});
