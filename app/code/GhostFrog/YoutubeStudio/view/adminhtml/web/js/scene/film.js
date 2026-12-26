/** Plays the one 3D scene of an episode, shot after shot. */
import {sizeOf} from './clip.js';
import {Stage} from './stage.js';

const page = document.querySelector('[data-film]'), {shots} = JSON.parse(page.dataset.film);
const find = name => page.querySelector(name), slider = find('input[type=range]'), said = find('[data-said]'), strip = find('.gfs-strip');
let reel = [], total = 0, time = 0, playing = null, stage = null, loaded = null;

/** Lays the shots end to end. */
function thread() {
    total = 0;
    reel = shots.filter(shot => shot.scene).map(shot => ({...shot, start: total, end: total += shot.scene.seconds}));
    loaded = null;
    slider.max = total;
    find('.gfs-screen').hidden = !reel.length;
    find('[data-none]').hidden = !!reel.length;
    if (reel.length && !stage) {
        const canvas = find('canvas'), [width, height] = sizeOf(reel[0].scene);
        stage = new Stage(canvas);
        stage.size(width / 2, height / 2);
        find('.gfs-screen').classList.toggle('gfs-wide', width > height);
    }
}

function show(to) {
    if (!reel.length) return;
    time = Math.max(0, Math.min(to, total - .001));
    const shot = reel.find(item => time < item.end) ?? reel.at(-1);
    if (loaded !== shot) {
        stage.load(shot.scene);
        loaded = shot;
        find('[data-line]').textContent = shot.said;
        strip.querySelectorAll('[data-id]').forEach(item => item.setAttribute('aria-current', item.dataset.id === shot.id));
    }
    stage.draw(time - shot.start);
    slider.value = time;
    find('output').textContent = `${time.toFixed(1)} of ${total.toFixed(0)} seconds`;
}

function play(on) {
    cancelAnimationFrame(playing);
    playing = null;
    find('[data-play]').textContent = on ? 'Pause' : 'Play';
    if (!on) return;
    let last = null;
    const step = now => {
        // Building the next place can take a moment; the film waits for it instead of skipping ahead.
        const to = time + (last === null ? 0 : Math.min(.1, (now - last) / 1000));
        last = now;
        show(to >= total - .002 ? 0 : to);
        playing = requestAnimationFrame(step);
    };
    playing = requestAnimationFrame(step);
}

strip.addEventListener('gfs-go', ({detail: id}) => {
    const shot = reel.find(item => item.id === id);
    if (!shot) { said.textContent = 'That scene is not in the 3D yet.'; return; }
    play(false);
    show(shot.start);
    find('.gfs-screen').scrollIntoView({behavior: 'smooth', block: 'nearest'});
});
document.addEventListener('gfs-order', ({detail: ids}) => {
    const at = loaded, into = at ? time - at.start : 0;
    shots.sort((one, two) => ids.indexOf(one.id) - ids.indexOf(two.id));
    thread();
    show((reel.find(item => item.id === at?.id)?.start ?? 0) + into);
});
find('[data-play]').addEventListener('click', () => play(playing === null));
slider.addEventListener('input', () => { play(false); show(Number(slider.value)); });
thread();
show(0);
