/**
 * Plays the video with its sound as it is set on the page, changing as you change it. The renderer makes the finished video from
 * the same recording with the same sums, in renderer/ghostfrog_renderer/mixer.py. Change one and the other must change too.
 */
define([], function () {
    'use strict';

    var DOWN = 0.25, UP = 0.6, NEAR = 1, LOUDER = 1.8, RECORDED = 24000,
        sample = null, playing = null, booth = null;

    function each(where, selector, run) { Array.prototype.forEach.call(where.querySelectorAll(selector), run); }

    /** How loud the music is over time, as [second, share] points with straight lines between them. */
    function duck(lines, drop) {
        var spans = [], points = [];

        lines.slice().sort(function (a, b) { return a.start - b.start; }).forEach(function (line) {
            var last = spans[spans.length - 1];

            if (last && line.start - last[1] < NEAR) { last[1] = Math.max(last[1], line.end); } else { spans.push([line.start, line.end]); }
        });
        spans.forEach(function (span) { points.push([span[0] - DOWN, 1], [span[0], drop], [span[1], drop], [span[1] + UP, 1]); });
        return points;
    }

    /** Sets a volume that follows points from a moment on. */
    function follow(gain, points, time, now) {
        var before = null, after = null, value;

        points.forEach(function (point) {
            if (point[0] <= time) { before = point; } else if (!after) { after = point; }
        });
        value = !before ? (after ? after[1] : 1) : !after ? before[1]
            : before[1] + (after[1] - before[1]) * (time - before[0]) / (after[0] - before[0]);
        gain.cancelScheduledValues(0);
        gain.setValueAtTime(value, now);
        points.forEach(function (point) { if (point[0] > time) { gain.linearRampToValueAtTime(point[1], now + point[0] - time); } });
    }

    function clock(seconds) { return Math.floor(seconds / 60) + ':' + String(Math.floor(seconds % 60)).padStart(2, '0'); }

    /** Where samples are played, at their volume and with their echo. */
    function open(url) {
        var context = new (window.AudioContext || window.webkitAudioContext)(), room = context.createConvolver(), quieter = context.createGain();

        booth = {context: context, voice: context.createGain(), echo: context.createGain()};
        booth.voice.connect(context.destination);
        room.normalize = false;
        quieter.gain.value = RECORDED / context.sampleRate;
        booth.voice.connect(booth.echo).connect(room).connect(quieter).connect(context.destination);
        if (url) {
            fetch(url, {credentials: 'same-origin'}).then(function (answer) { return answer.arrayBuffer(); })
                .then(function (data) { return context.decodeAudioData(data); }).then(function (made) { room.buffer = made; }).catch(function () {});
        }
    }

    function samples(desk) {
        var made = JSON.parse(desk.dataset.tryouts);

        each(desk, '[data-sample]', function (button) {
            var track = button.closest('[data-person]'), speed = track.querySelector('[data-speed]'),
                volume = track.querySelector('[data-volume]'), echo = track.querySelector('[data-echo]');

            function set() {
                sample.playbackRate = Number(speed.value) / 100;
                booth.voice.gain.value = Number(volume.value) / 100;
                booth.echo.gain.value = Number(echo.value) / 100;
            }

            function hear() {
                var url = made[track.querySelector('[data-voice]').value + '-' + track.querySelector('[data-depth]').value], was = button.textContent;

                if (sample) { sample.pause(); }
                if (playing) { playing.stop(); }
                if (!url) {
                    button.textContent = 'Not made yet';
                    button.title = 'The renderer makes the samples when it has nothing else to do. Leave it running for a few minutes, then refresh.';
                    window.setTimeout(function () { button.textContent = was; }, 2500);
                    return;
                }
                if (!booth) { open(made.echo); }
                booth.context.resume();
                sample = new Audio(url);
                booth.context.createMediaElementSource(sample).connect(booth.voice);
                set();
                sample.dataset.of = track.dataset.person;
                // Changed again before it got going, it is stopped for the next one.
                sample.play().catch(function () {});
            }

            button.addEventListener('click', hear);
            [track.querySelector('[data-voice]'), track.querySelector('[data-depth]'), speed].forEach(function (field) { field.addEventListener('change', hear); });
            // These are heard in the video while it plays.
            [volume, echo].forEach(function (field) { field.addEventListener('change', function () { if (!playing || !playing.on()) { hear(); } }); });
            [speed, volume, echo].forEach(function (field) {
                field.addEventListener('input', function () {
                    if (sample && !sample.paused && sample.dataset.of === track.dataset.person) { set(); }
                });
            });
        });
    }

    /** Says when something was changed that has to be spoken again. */
    function spoken(desk) {
        var notice = desk.querySelector('[data-stale]'), finish = desk.querySelector('button[value=finish]'), again = desk.querySelector('button[value=rerender]');

        function look() {
            var stale = false;

            each(desk, '[data-made]', function (field) { stale = stale || field.value !== field.dataset.made; });
            notice.hidden = !stale;
            finish.disabled = stale;
            finish.className = stale ? 'action-secondary' : 'action-primary';
            again.className = stale ? 'action-primary' : 'action-secondary';
        }

        desk.addEventListener('change', look);
        desk.addEventListener('input', look);
        look();
    }

    function player(desk) {
        var plan = JSON.parse(desk.dataset.player), screen = desk.querySelector('[data-screen]'), button = desk.querySelector('[data-play]'),
            slider = desk.querySelector('[data-time]'), time = desk.querySelector('[data-clock]'), says = desk.querySelector('[data-says]'),
            tune = desk.querySelector('[data-tune]'), from = desk.querySelector('[data-from]'),
            context = null, ready = null, people = {}, lines = {}, going = [], began = null, wanted = false, held = false,
            music = new Audio(), room, whole, musicVolume, ducked, faded, recording;

        function share(selector, where) { return Number((where || desk).querySelector(selector).value) / 100; }

        function track(line) { return desk.querySelector('[data-person="' + line.key + '"]'); }

        function row(line) { return desk.querySelector('[data-line="' + line.id + '"]'); }

        function get(url) {
            return fetch(url, {credentials: 'same-origin'}).then(function (answer) {
                if (!answer.ok) { throw new Error(answer.status); }
                return answer.arrayBuffer();
            }).then(function (data) { return context.decodeAudioData(data); });
        }

        function volume(value) {
            var gain = context.createGain();

            gain.gain.value = value;
            return gain;
        }

        function load() {
            context = new (window.AudioContext || window.webkitAudioContext)();
            whole = volume(LOUDER);
            whole.connect(context.destination);
            room = context.createConvolver();
            room.normalize = false;
            // The room was recorded with fewer samples a second than it is played with.
            room.connect(volume(RECORDED / context.sampleRate)).connect(whole);
            musicVolume = volume(0);
            ducked = volume(1);
            faded = volume(1);
            context.createMediaElementSource(music).connect(musicVolume).connect(ducked).connect(faded).connect(whole);
            each(desk, '[data-person]', function (person) {
                var voice = volume(1), echo = volume(0);

                voice.connect(whole);
                voice.connect(echo).connect(room);
                people[person.dataset.person] = {voice: voice, echo: echo};
            });
            plan.lines.forEach(function (line) {
                lines[line.id] = volume(1);
                lines[line.id].connect(line.key ? people[line.key].voice : whole);
            });
            return Promise.all([get(plan.voices), get(plan.echo)]).then(function (made) { recording = made[0]; room.buffer = made[1]; });
        }

        /** Every volume as it is on the page now. */
        function set() {
            var now;

            if (!context) { return; }
            now = context.currentTime;
            each(desk, '[data-person]', function (person) {
                people[person.dataset.person].voice.gain.setTargetAtTime(share('[data-volume]', person), now, 0.02);
                people[person.dataset.person].echo.gain.setTargetAtTime(share('[data-echo]', person), now, 0.02);
            });
            plan.lines.forEach(function (line) { if (row(line)) { lines[line.id].gain.setTargetAtTime(share('[data-line-volume]', row(line)), now, 0.02); } });
            musicVolume.gain.setTargetAtTime(share('[data-music-volume]'), now, 0.02);
            if (began) { drop(began.at + now - began.when, now); }
        }

        function drop(at, now) { follow(ducked.gain, duck(plan.lines, 1 - share('[data-duck]')), at, now); }

        function silence() {
            going.forEach(function (source) { source.stop(); });
            going = [];
            music.pause();
            began = null;
        }

        /** Starts every sound from where the picture is. */
        function sound() {
            var at = screen.currentTime, now = context.currentTime, chosen = tune ? tune.selectedOptions[0].dataset.url : '', seek;

            silence();
            began = {at: at, when: now};
            plan.lines.forEach(function (line) {
                var source, start = Math.max(at, line.start);

                if (line.end <= start) { return; }
                source = context.createBufferSource();
                source.buffer = recording;
                source.connect(lines[line.id]);
                source.start(now + start - at, start, line.end - start);
                going.push(source);
            });
            drop(at, now);
            follow(faded.gain, [[plan.length - plan.fade, 1], [plan.length, 0]], at, now);
            if (!chosen) { return; }
            if (music.dataset.url !== chosen) {
                music.dataset.url = chosen;
                music.src = chosen;
                music.loop = true;
            }
            seek = function () {
                var into = Number(from.value || 0) + screen.currentTime;

                music.currentTime = music.duration ? into % music.duration : into;
            };
            if (music.readyState > 0) { seek(); } else { music.addEventListener('loadedmetadata', seek, {once: true}); }
            music.play().catch(function (error) {
                // Stopped before it got going, by a jump or by Pause, is not a fault.
                if (error.name !== 'AbortError') { says.textContent = 'This music cannot be played here.'; }
            });
        }

        function stop() {
            wanted = false;
            screen.pause();
            if (context) { silence(); }
            button.textContent = 'Play';
        }

        function play() {
            wanted = true;
            button.textContent = 'Pause';
            if (sample) { sample.pause(); }
            if (!ready) {
                says.textContent = 'Getting the sound ready...';
                ready = load();
            }
            // Straight away, while it still counts as your click.
            context.resume();
            ready.then(function () {
                says.textContent = '';
                set();
                if (wanted) { return screen.play(); }
            }).catch(function () {
                ready = null;
                stop();
                says.textContent = 'It could not be played. Refresh the page and try again.';
            });
        }

        function go(to) {
            screen.currentTime = Math.max(0, Math.min(plan.length - 0.05, to));
            if (!wanted) { play(); }
        }

        function show() {
            if (!held) { slider.value = screen.currentTime; }
            time.textContent = clock(screen.currentTime) + ' / ' + clock(plan.length);
            plan.lines.forEach(function (line) {
                if (row(line)) { row(line).classList.toggle('gfs-now', screen.currentTime >= line.start && screen.currentTime < line.end); }
            });
        }

        screen.src = plan.picture;
        slider.max = plan.length;
        screen.addEventListener('playing', function () { if (wanted && !screen.seeking) { sound(); } });
        screen.addEventListener('waiting', function () { if (context) { silence(); } });
        screen.addEventListener('seeking', function () { if (context) { silence(); } show(); });
        screen.addEventListener('seeked', function () { if (wanted && !screen.paused && screen.readyState > 2 && !began) { sound(); } });
        screen.addEventListener('ended', stop);
        screen.addEventListener('timeupdate', function () {
            show();
            // The picture may fall behind on a busy computer. The sound goes back to it.
            if (began && Math.abs(screen.currentTime - began.at - context.currentTime + began.when) > 0.15) { sound(); }
        });
        screen.addEventListener('click', function () { (wanted ? stop : play)(); });
        button.addEventListener('click', function () { (wanted ? stop : play)(); });
        slider.addEventListener('input', function () { held = true; screen.currentTime = Number(slider.value); });
        slider.addEventListener('change', function () { held = false; });
        desk.addEventListener('input', set);
        [tune, from].forEach(function (field) { if (field) { field.addEventListener('change', function () { if (began) { sound(); } }); } });
        each(desk, '[data-from-line]', function (jump) { jump.addEventListener('click', function () { go(Number(jump.dataset.fromLine) - 0.3); }); });
        each(desk, '[data-first]', function (first) {
            first.addEventListener('click', function () {
                var line = plan.lines.find(function (one) { return track(one) === first.closest('[data-person]'); });

                if (line) { go(line.start - 0.3); }
            });
        });
        show();
        playing = {stop: stop, on: function () { return wanted; }};
    }

    document.addEventListener('click', function (event) {
        var tab = event.target.closest('[data-tab]');

        if (!tab || tab.dataset.tab === 'Mixer') { return; }
        if (sample) { sample.pause(); }
        if (playing) { playing.stop(); }
    });

    return function () {
        var desk = document.querySelector('.gfs-mixer');

        if (!desk || desk.dataset.on) { return; }
        desk.dataset.on = '1';
        if (playing) { playing.stop(); playing = null; }
        each(desk, '.gfs-slide input', function (input) {
            input.addEventListener('input', function () { input.nextElementSibling.textContent = input.value + '%'; });
        });
        samples(desk);
        if (desk.dataset.player) {
            spoken(desk);
            player(desk);
        }
    };
});
