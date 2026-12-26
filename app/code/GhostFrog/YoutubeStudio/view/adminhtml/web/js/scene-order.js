/**
 * Puts scenes in order by dragging: their pictures, on the Scenes tab or the 3D Scene tab, or the scenes themselves. Everything on the page follows,
 * and hears of it as "gfs-order". Clicking a picture goes to its scene, or tells the 3D scene to with "gfs-go".
 */
define(['jquery', 'jquery/ui-modules/widgets/sortable'], function ($) {
    'use strict';

    return function (strips) {
        var rows = document.querySelector('.gfs-rows'), all = Array.prototype.slice.call(strips), saving = Promise.resolve(),
            read = function (list, name) { return Array.prototype.map.call(list.querySelectorAll('[data-' + name + ']'), function (item) { return item.getAttribute('data-' + name); }); },
            kept = read(all[0], 'id');

        function tell(text) {
            document.querySelectorAll('[data-ordered]').forEach(function (place) { place.textContent = text; });
        }

        /** Puts every picture, scene and number in an order. */
        function follow(ids) {
            ids.forEach(function (id, n) {
                var row = rows.querySelector('[data-scene-id="' + id + '"]');

                all.forEach(function (strip) {
                    var item = strip.querySelector('[data-id="' + id + '"]');

                    item.querySelector('b').textContent = n + 1;
                    strip.appendChild(item);
                });
                row.querySelector('[data-number]').textContent = 'Scene ' + (n + 1);
                rows.appendChild(row);
            });
            document.dispatchEvent(new CustomEvent('gfs-order', {detail: ids}));
        }

        function save(wanted) {
            var form = new FormData();

            follow(wanted);
            tell('Saving');
            form.append('form_key', document.querySelector('.gfs-form [name=form_key]').value);
            form.append('order', wanted.join());
            // One after another, so the last order dragged is the one that is kept.
            saving = saving.then(function () {
                return fetch(all[0].dataset.order, {method: 'POST', body: form, headers: {'X-Requested-With': 'XMLHttpRequest'}});
            }).then(function (reply) { return reply.json(); }).then(function (answer) {
                if (!answer.saved) { throw new Error(answer.error || answer.message); }
                kept = wanted;
                tell('Saved');
            }).catch(function (error) {
                follow(kept);
                tell('Not moved: ' + (error.message || 'you may have been signed out'));
            });
        }

        function draggable(list, name, options) {
            var before;

            $(list).sortable($.extend({distance: 6, tolerance: 'pointer', placeholder: 'gfs-gap', forcePlaceholderSize: true,
                start: function () { before = kept.join(); },
                stop: function () {
                    var wanted = read(list, name);

                    if (wanted.join() !== before) { save(wanted); }
                }}, options));
        }

        all.forEach(function (strip) {
            $(strip).on('click keydown', '[role=button]', function (event) {
                var id = this.parentNode.dataset.id, row = strip.parentNode.contains(rows) && rows.querySelector('[data-scene-id="' + id + '"]');

                if (event.type === 'keydown' && event.key !== 'Enter') { return; }
                event.preventDefault();
                if (row) {
                    row.scrollIntoView({behavior: 'smooth', block: 'center'});
                } else {
                    strip.dispatchEvent(new CustomEvent('gfs-go', {detail: id}));
                }
            });
            if (strip.dataset.order) { draggable(strip, 'id', {items: '> li'}); }
        });
        if (all[0].dataset.order) { draggable(rows, 'scene-id', {items: '> [data-scene-id]', handle: '.gfs-grip', axis: 'y'}); }
    };
});
