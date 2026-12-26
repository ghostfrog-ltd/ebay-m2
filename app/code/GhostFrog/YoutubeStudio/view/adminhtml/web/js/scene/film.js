/** Plays the one 3D scene of an episode, shot after shot, and passes on what to change. */
import {sizeOf} from './clip.js';
import {Stage} from './stage.js';

const page = document.querySelector('[data-film]'), {tell, shots, ...given} = JSON.parse(page.dataset.film);
const find = name => page.querySelector(name), slider = find('input[type=range]'), words = find('.gfs-direct textarea:not([name])'), said = find('[data-said]');
let {talk} = given, reel = [], total = 0, time = 0, playing = null, stage = null, loaded = null;

/** Lays the shots end to end. */
function thread() {
    total = 0;
    reel = shots.filter(shot => shot.scene).map(shot => ({...shot, start: total, end: total += shot.scene.seconds}));
    loaded = null;
    slider.max = total;
    find('.gfs-screen').hidden = !reel.length;
    page.querySelectorAll('[data-some]').forEach(item => { item.hidden = !reel.length; });
    find('[data-none]').hidden = !!reel.length;
    const make = find('[data-make]');
    if (make) {
        const rest = reel.length && reel.length < shots.length;
        make.dataset.make = rest ? 'rest' : reel.length ? 'again' : 'new';
        make.textContent = {rest: 'Make the rest', again: 'Make it again', new: 'Make the 3D scene'}[make.dataset.make];
        make.className = reel.length ? 'action-secondary' : 'action-primary';
    }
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
        find('[data-board]').querySelectorAll('button').forEach(item => item.setAttribute('aria-current', item.dataset.id === shot.id));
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

function drawTalk() {
    find('[data-talk]').replaceChildren(...talk.map(({who, text}) => Object.assign(document.createElement('li'), {className: who === 'you' ? 'gfs-you' : '', textContent: text})));
    find('[data-talk]').scrollTop = 1e6;
}

/** Each shot as its picture, how it starts and how it ends, six shots to a sheet, for Claude to compare. */
export async function sheets() {
    const [width, height] = sizeOf(reel[0].scene), w = width > height ? 320 : 200, h = Math.round(w * height / width), canvas = document.createElement('canvas'), eye = new Stage(canvas), made = [];
    eye.size(w * 2, h * 2);
    const across = width > height ? 1 : 2;
    for (let n = 0; n < reel.length; n += 6) {
        const few = reel.slice(n, n + 6), sheet = document.createElement('canvas'), gap = 14, pen = sheet.getContext('2d');
        sheet.width = across * (w * 3 + gap);
        sheet.height = Math.ceil(few.length / across) * (h + 30);
        pen.fillStyle = '#fff';
        pen.fillRect(0, 0, sheet.width, sheet.height);
        for (const [i, shot] of few.entries()) {
            const x = i % across * (w * 3 + gap), y = Math.floor(i / across) * (h + 30) + 26;
            pen.fillStyle = '#000';
            pen.font = 'bold 18px sans-serif';
            pen.fillText(`${shot.id.toUpperCase()}: picture, start, later`, x + 4, y - 7);
            if (shot.picture) {
                const picture = Object.assign(new Image(), {src: shot.picture});
                await picture.decode();
                const scale = Math.max(w / picture.width, h / picture.height), cw = w / scale, ch = h / scale;
                pen.drawImage(picture, (picture.width - cw) / 2, (picture.height - ch) / 2, cw, ch, x, y, w - 2, h);
            }
            eye.load(shot.scene);
            for (const [k, at] of [0, shot.scene.seconds * .6].entries()) {
                eye.draw(at);
                pen.drawImage(canvas, x + w * (k + 1), y, w - 2, h);
            }
        }
        made.push({ids: few.map(shot => shot.id).join(), blob: await new Promise(done => sheet.toBlob(done, 'image/jpeg', .85))});
    }
    eye.renderer.dispose();
    eye.renderer.forceContextLoss();
    return made;
}

async function send(what, fields = []) {
    const form = new FormData();
    form.append('form_key', document.querySelector('.gfs-form [name=form_key]').value);
    form.append('do', what);
    const told = document.querySelector('[name=film_prompt]');
    if (told) form.append('film_prompt', told.value);
    for (const field of fields) form.append(...field);
    const reply = await fetch(tell, {method: 'POST', body: form, headers: {'X-Requested-With': 'XMLHttpRequest'}}), answer = await reply.json().catch(() => null);
    if (!answer?.scenes) throw new Error(typeof answer?.error === 'string' ? answer.error : answer?.message ?? 'That did not work. You may have been signed out: sign in on another tab, then try again.');
    for (const shot of shots) shot.scene = answer.scenes.find(item => item.id === shot.id)?.scene ?? null;
    talk = answer.talk;
    drawTalk();
    thread();
}

const check = async () => send('check', (await sheets()).flatMap(({ids, blob}, n) => [['ids[]', ids], [`sheet[${n}]`, blob, 'sheet.jpg']]));

async function ask(what, text = '') {
    const buttons = page.querySelectorAll('[data-change], [data-make], .gfs-direct textarea'), started = Date.now(), before = time;
    let doing = text ? 'Claude is changing it' : 'Claude is building it from the script, the pictures and your instructions';
    const tick = () => { said.textContent = `${doing}, ${Math.round((Date.now() - started) / 1000)} seconds`; }, clock = setInterval(tick, 1000);
    play(false);
    tick();
    buttons.forEach(item => { item.disabled = true; });
    try {
        await send(what, [['words', text]]);
        if (!text) {
            // It cannot see what it makes while making it, so it is shown.
            show(0);
            doing = 'Claude is comparing it with the pictures and putting it right';
            await check();
        }
        words.value = '';
        said.textContent = '';
        show(text ? before : 0);
        play(true);
    } catch (error) {
        said.textContent = error.message;
    } finally {
        clearInterval(clock);
        buttons.forEach(item => { item.disabled = false; });
    }
}

find('[data-board]').replaceChildren(...shots.map(shot => {
    const button = Object.assign(document.createElement('button'), {type: 'button', title: shot.said});
    button.dataset.id = shot.id;
    if (shot.picture) button.append(Object.assign(new Image(), {src: shot.picture, alt: shot.id, loading: 'lazy'}));
    else button.textContent = shot.id;
    button.addEventListener('click', () => { play(false); show(reel.find(item => item.id === shot.id)?.start ?? 0); });
    return button;
}));
find('[data-play]').addEventListener('click', () => play(playing === null));
slider.addEventListener('input', () => { play(false); show(Number(slider.value)); });
find('[data-change]')?.addEventListener('click', () => words.value.trim() ? ask('change', words.value.trim()) : words.focus());
find('[data-make]')?.addEventListener('click', event => {
    const what = event.target.dataset.make;
    if (what !== 'again' || window.confirm('Start again? This replaces the 3D scene and everything you changed in it.')) ask(what);
});
thread();
drawTalk();
show(0);
