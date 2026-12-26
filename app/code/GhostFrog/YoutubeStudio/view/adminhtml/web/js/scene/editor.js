/** Runs the page of one 3D scene: plays it, passes on what to change, and makes its clip. */
import {makeClip, sizeOf} from './clip.js';
import {clamp} from './motion.js';
import {Stage} from './stage.js';

const page = document.getElementById('gfs3'), settings = JSON.parse(page.dataset.settings);
const find = name => page.querySelector(`[data-${name}]`), button = name => page.querySelector(`[data-do="${name}"]`);
let {scene, talk} = settings, time = 0, playing = null, busy = false;
const past = [], stage = new Stage(find('canvas'));

function say(text, bad = false) {
    find('said').textContent = text;
    find('said').classList.toggle('gfs3-bad', bad);
}

function show(to = time) {
    time = clamp(to, 0, scene.seconds);
    stage.draw(time);
    find('time').value = time;
    find('clock').textContent = `${time.toFixed(1)} of ${scene.seconds} seconds`;
}

function play(on) {
    cancelAnimationFrame(playing);
    playing = null;
    button('play').textContent = on ? 'Pause' : 'Play';
    if (!on) return;
    let last = null;
    const step = now => {
        const to = time + (last === null ? 0 : (now - last) / 1000);
        last = now;
        show(to >= scene.seconds ? 0 : to);
        playing = requestAnimationFrame(step);
    };
    playing = requestAnimationFrame(step);
}

function open(next) {
    scene = next;
    stage.load(scene);
    find('time').max = scene.seconds;
    show(0);
}

function drawTalk() {
    find('talk').replaceChildren(...talk.map(({who, text}) => {
        const line = document.createElement('li');
        line.className = who === 'claude' ? 'gfs3-claude' : 'gfs3-you';
        line.textContent = text;
        return line;
    }));
    find('talk').scrollTop = find('talk').scrollHeight;
}

async function send(url, fields) {
    const form = new FormData();
    form.append('form_key', settings.formKey);
    for (const [key, value] of Object.entries(fields)) form.append(key, ...[value].flat());
    const reply = await fetch(url, {method: 'POST', body: form, headers: {'X-Requested-With': 'XMLHttpRequest'}});
    const answer = await reply.json().catch(() => null);
    if (!answer || answer.ajaxExpired) throw new Error('That did not work. You may have been signed out: sign in on another tab, then try again.');
    if (answer.error) throw new Error(typeof answer.error === 'string' ? answer.error : answer.message);
    return answer;
}

async function working(task) {
    if (busy) return;
    busy = true;
    page.querySelectorAll('[data-busy]').forEach(item => { item.disabled = true; });
    try {
        await task();
    } catch (error) {
        say(error.message, true);
    } finally {
        busy = false;
        page.querySelectorAll('[data-busy]').forEach(item => { item.disabled = false; });
        button('undo').disabled = past.length === 0;
    }
}

/** @param words Empty to carry on with what was asked before and not answered. */
const tell = words => working(async () => {
    const before = scene, started = Date.now(), had = talk;
    if (words) talk = [...talk.at(-1)?.who === 'you' ? talk.slice(0, -1) : talk, {who: 'you', text: words}];
    drawTalk();
    const clock = setInterval(() => say(`Claude is working on it, ${Math.round((Date.now() - started) / 1000)} seconds`), 1000);
    say('Claude is working on it');
    try {
        const answer = await send(settings.tell, {words});
        if (had.some(line => line.who === 'claude')) past.push(before);
        talk = answer.talk;
        find('name').textContent = answer.name;
        find('words').value = '';
        drawTalk();
        open(answer.scene);
        say('');
        play(true);
    } finally {
        clearInterval(clock);
    }
    find('words').focus();
});

const actions = {
    play: () => play(playing === null),
    tell: () => {
        const words = find('words').value.trim();
        if (words || talk.at(-1)?.who === 'you') tell(words);
    },
    undo: () => working(async () => {
        const back = past.at(-1), answer = await send(settings.save, {scene: JSON.stringify(back), undo: 1});
        past.pop();
        talk = answer.talk;
        drawTalk();
        open(back);
        play(true);
    }),
    export: () => working(async () => {
        play(false);
        const clip = await makeClip(structuredClone(scene), share => say(`Making the clip, ${Math.round(share * 100)}%`));
        say('Saving the clip');
        const answer = await send(settings.save, {clip: [clip, 'clip.mp4']});
        find('clip').src = find('download').href = answer.clip;
        find('made').hidden = false;
        say(answer.used ? 'The clip is in the episode' : 'The clip is ready below');
    }),
};
page.addEventListener('click', event => actions[event.target.closest('[data-do]')?.dataset.do]?.());
find('words').addEventListener('keydown', event => {
    if (event.key === 'Enter' && !event.shiftKey && !event.isComposing) {
        event.preventDefault();
        actions.tell();
    }
});
find('time').addEventListener('input', event => { play(false); show(Number(event.target.value)); });
document.getElementById('gfs3-delete').addEventListener('submit', event => {
    if (!window.confirm(event.target.querySelector('[data-ask]').dataset.ask)) event.preventDefault();
});
window.addEventListener('beforeunload', event => { if (busy) event.preventDefault(); });

const [width, height] = sizeOf(scene);
stage.size(width / 2, height / 2);
find('canvas').style.aspectRatio = `${width} / ${height}`;
open(scene);
drawTalk();
if (settings.waiting) tell('');
