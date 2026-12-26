/** Runs the page of one 3D scene: play it, change it, save it and make its clip. */
import {makeClip} from './clip.js';
import {cameraAt, clamp, personAt, retime} from './motion.js';
import {Stage} from './stage.js';

const page = document.getElementById('gfs3'), settings = JSON.parse(page.dataset.settings);
const find = name => page.querySelector(`[data-${name}]`), button = name => page.querySelector(`[data-do="${name}"]`);
const round = value => Math.round(value * 100) / 100;
let scene = settings.scene, time = 0, playing = null, busy = false, dirty = false;
let settled = JSON.stringify(scene);
const past = [], stage = new Stage(find('canvas'));
const person = () => scene.people[0];
const keysOf = {person: () => person().keys, camera: () => scene.camera.keys, furniture: () => scene.room.furniture};

/* Saying what happened */

function say(text, bad = false) {
    find('said').textContent = text;
    find('said').classList.toggle('gfs3-bad', bad);
}

/** After a change is finished: remembers how it was, for Undo. */
function settle() {
    const now = JSON.stringify(scene);
    if (now === settled) return;
    past.push(settled);
    if (past.length > 100) past.shift();
    settled = now;
    dirty = true;
    button('undo').disabled = false;
    say('Not saved yet');
}

/* Drawing */

function show(to = time) {
    time = clamp(to, 0, scene.seconds);
    stage.draw(time);
    find('time').value = time;
    find('clock').textContent = `${time.toFixed(1)} of ${scene.seconds} s`;
    const here = personAt(person(), time, cameraAt(scene.camera, time)), view = cameraAt(scene.camera, time);
    find('map').querySelector('[data-here=person]')?.setAttribute('transform', `translate(${here.x} ${here.z}) rotate(${-here.turn * 180 / Math.PI})`);
    find('map').querySelector('[data-here=camera]')?.setAttribute('transform', `translate(${view.x} ${view.z})`);
    for (const row of page.querySelectorAll('tr[data-t]')) row.classList.toggle('gfs3-now', Math.abs(row.dataset.t - time) < .02);
}

function play(on) {
    cancelAnimationFrame(playing);
    playing = null;
    button('play').textContent = on ? 'Pause' : 'Play';
    if (!on) return;
    let last = null;
    if (time >= scene.seconds) time = 0;
    const step = now => {
        const to = time + (last === null ? 0 : (now - last) / 1000);
        last = now;
        show(to >= scene.seconds ? 0 : to);
        playing = requestAnimationFrame(step);
    };
    playing = requestAnimationFrame(step);
}

const svg = (tag, about, ...inside) => {
    const item = document.createElementNS('http://www.w3.org/2000/svg', tag);
    for (const [key, value] of Object.entries(about)) item.setAttribute(key, value);
    item.append(...inside);
    return item;
};

/** The room from above, with the front at the bottom. */
function drawMap() {
    const map = find('map'), {width, depth, furniture} = scene.room, all = [...person().keys, ...scene.camera.keys];
    const far = (axis, edge, way) => way * Math.max(edge, ...all.map(key => way * key[axis] + .4)) + way * .3;
    const left = far('x', width / 2, -1), right = far('x', width / 2, 1), top = far('z', depth / 2, -1), bottom = far('z', depth / 2 + 1, 1);
    map.setAttribute('viewBox', `${left} ${top} ${right - left} ${bottom - top}`);
    const sizes = {table: [1.3, .75], chair: [.46, .46], sofa: [2, .8], lamp: [.4, .4], shelf: [.9, .32]};
    const path = (keys, colour) => svg('polyline', {points: keys.map(key => `${key.x},${key.z}`).join(' '), fill: 'none', stroke: colour, 'stroke-width': .04, 'stroke-dasharray': '.12 .08'});
    const dots = (name, keys, colour) => keys.map((key, i) => svg('g', {'data-drag': name, 'data-i': i, transform: `translate(${key.x} ${key.z})`},
        svg('circle', {r: .17, fill: colour, stroke: '#fff', 'stroke-width': .03}), svg('text', {y: .07, fill: '#fff'}, String(i + 1))));
    map.replaceChildren(
        svg('rect', {x: -width / 2, y: -depth / 2, width, height: depth, fill: '#fff', stroke: '#8a8a8a', 'stroke-width': .05}),
        ...furniture.map((item, i) => {
            const [w, d] = sizes[item.kind];
            return svg('g', {'data-drag': 'furniture', 'data-i': i, transform: `translate(${item.x} ${item.z}) rotate(${-item.turn})`},
                svg('title', {}, settings.furniture[item.kind]), svg('rect', {x: -w / 2, y: -d / 2, width: w, height: d, fill: '#d9cbb8', stroke: '#a08c70', 'stroke-width': .02}),
                svg('line', {x1: -w / 2, x2: w / 2, y1: -d / 2 + .03, y2: -d / 2 + .03, stroke: '#a08c70', 'stroke-width': .06}));
        }),
        path(person().keys, '#1f6fb5'), path(scene.camera.keys, '#c65a11'),
        ...dots('camera', scene.camera.keys, '#c65a11'), ...dots('person', person().keys, '#1f6fb5'),
        svg('g', {'data-here': 'person', 'pointer-events': 'none'}, svg('path', {d: 'M-.13 .19 L0 .36 L.13 .19 Z', fill: '#0d3d68'}), svg('circle', {r: .21, fill: 'none', stroke: '#0d3d68', 'stroke-width': .04})),
        svg('g', {'data-here': 'camera', 'pointer-events': 'none'}, svg('circle', {r: .22, fill: 'none', stroke: '#7a3305', 'stroke-width': .04})));
}

/* The lists of moments */

const element = (tag, about = {}, ...inside) => {
    const item = Object.assign(document.createElement(tag), about);
    item.append(...inside);
    return item;
};

/** Whether another moment in the same list is already at that second. */
const taken = (key, t) => [person().keys, scene.camera.keys].some(keys => keys.includes(key) && keys.some(other => other !== key && Math.abs(other.t - t) < .05));

/** A field tied to one value. Shows while typing, and counts as a change once finished. */
function field(owner, key, {label, choices, type = 'number', step = .1, low, high, redo = false}) {
    let input;
    if (choices) {
        const known = Object.entries(choices).map(([value, name]) => [type === 'number' ? Number(value) : value, name]);
        if (!known.some(([value]) => value === owner[key])) known.push([owner[key], String(owner[key])]);
        input = element('select', {className: 'admin__control-select'}, ...known.map(([value, name]) => element('option', {value, textContent: name})));
        input.value = owner[key];
    } else {
        input = element('input', {type, className: type === 'checkbox' ? '' : 'admin__control-text'});
        if (type === 'number') Object.assign(input, {step, min: low ?? '', max: high ?? ''});
        if (type === 'checkbox') input.checked = owner[key]; else input.value = owner[key];
    }
    input.setAttribute('aria-label', label);
    const read = () => type === 'checkbox' ? input.checked : type === 'number' ? Number(input.value) : input.value;
    input.addEventListener('input', () => {
        // Half-typed numbers wait, and times only move once typed in full, as the list is in order of time.
        if (redo || type === 'number' && (input.value === '' || !input.checkValidity() && !input.validity.stepMismatch)) return;
        owner[key] = read();
        stage.load(scene);
        drawMap();
        show('t' in owner ? owner.t : time);
    });
    input.addEventListener('change', () => {
        if (key === 't' && taken(owner, Number(input.value))) {
            say('There is already a moment at that second.', true);
            input.value = owner.t;
            return;
        }
        if (type === 'number') {
            const typed = input.value === '' ? owner[key] : Number(input.value);
            owner[key] = round(clamp(typed, low ?? -99, high ?? 999));
        } else owner[key] = read();
        settle();
        refresh('t' in owner ? owner.t : time);
    });
    return input;
}

function table(name, heads, rows) {
    const keys = keysOf[name]();
    page.querySelector(`[data-keys=${name}]`).replaceChildren(
        element('thead', {}, element('tr', {}, ...['', ...heads, ''].map(text => element('th', {textContent: text})))),
        element('tbody', {}, ...keys.map((key, i) => {
            const row = element('tr', {}), timed = name !== 'furniture';
            if (timed) row.dataset.t = key.t;
            const go = timed ? element('button', {type: 'button', className: 'gfs3-go', textContent: i + 1, title: 'Go to this moment', onclick: () => { play(false); show(key.t); }}) : '';
            const remove = timed && keys.length === 1 ? '' : element('button', {type: 'button', className: 'gfs3-go', textContent: 'Remove', onclick: () => {
                keys.splice(i, 1);
                if (timed) keys[0].t = 0;
                settle();
                refresh();
            }});
            row.append(...[go, ...rows(key, i), remove].map(cell => element('td', {}, cell)));
            return row;
        })));
}

function drawLists() {
    const spot = key => [field(key, 'x', {label: 'Left or right, metres', low: -15, high: 15}), field(key, 'z', {label: 'Back or front, metres', low: -15, high: 15})];
    const when = (key, i) => i === 0 ? 'Start' : field(key, 't', {label: 'Second', low: .01, high: scene.seconds, redo: true});
    table('person', ['Second', 'Then they', 'Facing', 'Left / right', 'Back / front'], (key, i) => [when(key, i),
        field(key, 'action', {label: 'Then they', choices: settings.actions, type: 'text'}),
        field(key, 'facing', {label: 'Facing', choices: settings.facings, type: 'text'}), ...spot(key)]);
    table('camera', ['Second', 'Height', 'Looks at', 'Lens', 'Left / right', 'Back / front', 'Cut to it'], (key, i) => [when(key, i),
        field(key, 'y', {label: 'Height, metres', low: .1, high: 8}), field(key, 'look', {label: 'Looks at', choices: settings.looks, type: 'text'}),
        field(key, 'lens', {label: 'Lens', choices: settings.lenses}), ...spot(key), i === 0 ? '' : field(key, 'cut', {label: 'Cut to it', type: 'checkbox'})]);
    table('furniture', ['', 'Turned', 'Left / right', 'Back / front'], key => [field(key, 'kind', {label: 'Furniture', choices: settings.furniture, type: 'text'}),
        field(key, 'turn', {label: 'Turned, degrees', step: 15, low: -360, high: 360}), ...spot(key)]);
    const label = (text, input) => element('label', {}, text, input);
    find('room').replaceChildren(
        label('Room width', field(scene.room, 'width', {label: 'Room width, metres', low: 2, high: 20})),
        label('Room depth', field(scene.room, 'depth', {label: 'Room depth, metres', low: 2, high: 20})),
        label('Ceiling', field(scene.room, 'height', {label: 'Ceiling height, metres', low: 2, high: 8})),
        label('Walls', field(scene.room, 'wall', {label: 'Wall colour', type: 'color'})),
        label('Person height', field(person(), 'height', {label: 'Person height, metres', step: .01, low: .8, high: 2.3})),
        label('Top', field(person(), 'colour', {label: 'Colour of their top', type: 'color'})));
}

/** Everything again, after a change to the scene. */
function refresh(to = time) {
    for (const keys of [person().keys, scene.camera.keys]) {
        keys.sort((a, b) => a.t - b.t);
        keys[0].t = 0;
        keys[0].cut &&= false;
    }
    stage.load(scene);
    find('time').max = scene.seconds;
    find('seconds').value = scene.seconds;
    drawMap();
    drawLists();
    show(to);
}

/* Dragging on the map */

let drag = null;
const point = event => new DOMPoint(event.clientX, event.clientY).matrixTransform(find('map').getScreenCTM().inverse());
find('map').addEventListener('pointerdown', event => {
    const held = event.target.closest('[data-drag]');
    if (!held || busy) return;
    event.preventDefault();
    const name = held.dataset.drag, key = keysOf[name]()[held.dataset.i], from = point(event);
    play(false);
    drag = {name, key, dx: key.x - from.x, dz: key.z - from.y, view: find('map').getAttribute('viewBox')};
    find('map').setPointerCapture(event.pointerId);
    show(key.t ?? time);
});
find('map').addEventListener('pointermove', event => {
    if (!drag) return;
    const to = point(event);
    drag.key.x = round(clamp(to.x + drag.dx, -12, 12));
    drag.key.z = round(clamp(to.y + drag.dz, -12, 12));
    if (drag.name === 'furniture') stage.load(scene);
    drawMap();
    // The map must not grow under the pointer.
    find('map').setAttribute('viewBox', drag.view);
    show(drag.key.t ?? time);
});
const drop = () => {
    if (!drag) return;
    const to = drag.key.t ?? time;
    drag = null;
    settle();
    refresh(to);
};
find('map').addEventListener('pointerup', drop);
find('map').addEventListener('pointercancel', drop);

/* Buttons */

function add(name) {
    const keys = keysOf[name](), t = round(time), same = keys.find(key => Math.abs(key.t - t) < .05);
    if (same) return say('There is already a moment there. Move the slider first.');
    const last = keys.filter(key => key.t < t).at(-1), view = cameraAt(scene.camera, t);
    const here = name === 'person' ? personAt(person(), t, view) : view;
    // Exactly where they are now, so adding one changes nothing until it is moved.
    keys.push(name === 'person' ? {...last, t, x: round(here.x), z: round(here.z)}
        : {...last, t, x: round(here.x), y: round(here.y), z: round(here.z), lens: Math.round(here.lens), cut: false});
    settle();
    refresh(t);
}

async function send(clip) {
    const form = new FormData();
    form.append('form_key', settings.formKey);
    form.append('name', find('name').value);
    form.append('scene', JSON.stringify(scene));
    if (clip) form.append('clip', clip, 'clip.mp4');
    const reply = await fetch(settings.save, {method: 'POST', body: form, headers: {'X-Requested-With': 'XMLHttpRequest'}});
    const answer = await reply.json().catch(() => null);
    if (!answer || answer.ajaxExpired) throw new Error('Not saved. You may have been signed out: sign in on another tab, then try again.');
    if (!answer.saved) throw new Error(answer.error || answer.message || 'Not saved.');
    return answer;
}

/** Nothing can be changed while saving, or the clip and the saved scene could differ. */
async function working(task) {
    if (busy) return;
    busy = true;
    play(false);
    page.querySelectorAll('.gfs3-top button, .gfs3-edit button, .gfs3-edit input, .gfs3-edit select, [data-seconds]').forEach(item => { item.disabled = true; });
    try {
        await task();
        dirty = false;
    } catch (error) {
        say(error.message, true);
    } finally {
        busy = false;
        page.querySelectorAll('button, input, select').forEach(item => { item.disabled = false; });
        button('undo').disabled = past.length === 0;
    }
}

const actions = {
    play: () => play(playing === null),
    undo: () => {
        scene = JSON.parse(past.pop());
        settled = JSON.stringify(scene);
        dirty = true;
        button('undo').disabled = past.length === 0;
        say('Not saved yet');
        refresh();
    },
    save: () => working(async () => {
        await send();
        say('Saved');
    }),
    export: () => working(async () => {
        const clip = await makeClip(structuredClone(scene), share => say(`Making the clip, ${Math.round(share * 100)}%`));
        say('Saving the clip');
        const {clip: url} = await send(clip);
        find('clip').src = find('download').href = url;
        find('made').hidden = false;
        say('Saved, and the clip is ready below');
    }),
    'add-person': () => add('person'),
    'add-camera': () => add('camera'),
    'add-furniture': () => {
        scene.room.furniture.push({kind: 'chair', x: round(scene.room.width / 3), z: round(scene.room.depth / 4), turn: 0});
        settle();
        refresh();
    },
};
page.addEventListener('click', event => actions[event.target.closest('[data-do]')?.dataset.do]?.());
find('time').addEventListener('input', event => { play(false); show(Number(event.target.value)); });
find('seconds').addEventListener('change', event => {
    const seconds = round(clamp(Number(event.target.value) || scene.seconds, 1, settings.longest)), share = time / scene.seconds;
    retime(scene, seconds);
    settle();
    refresh(share * seconds);
});
find('name').addEventListener('input', () => { dirty = true; say('Not saved yet'); });
document.getElementById('gfs3-delete').addEventListener('submit', event => {
    if (!window.confirm(event.target.querySelector('[data-ask]').dataset.ask)) event.preventDefault();
    else dirty = false;
});
window.addEventListener('beforeunload', event => { if (dirty || busy) event.preventDefault(); });

stage.size(540, 960);
refresh(0);
