/**
 * Where everyone and the camera are at any moment. Everything is worked out from the time alone, so the slider,
 * playing and the export always show the same thing. No drawing here.
 */
export const clamp = (value, low = 0, high = 1) => Math.max(low, Math.min(high, value));
export const mix = (a, b, share) => a + (b - a) * share;
export const ease = value => { const v = clamp(value); return v * v * (3 - 2 * v); };

const TURN = .5;    // Seconds to turn round, or to change what they are doing.
const WALK = 1.45;  // Metres in two steps, walking and running.
const RUN = 2.4;
const RUNS_AT = 2.5; // Metres a second.

/** Share of the way travelled. Speeds up only when starting from still, and slows only when coming to a stop. */
export function glide(share, start = true, stop = true) {
    const u = clamp(share), a = start ? .25 : 0, b = stop ? .25 : 0, speed = 1 / (1 - a / 2 - b / 2);
    if (u < a) return speed * u * u / (2 * a);
    if (u <= 1 - b) return speed * (u - a / 2);
    return 1 - speed * (1 - u) ** 2 / (2 * b);
}

/** The key in force at a time, its number, and how far it is to the next one. */
export function at(keys, time) {
    let i = 0;
    while (i + 1 < keys.length && keys[i + 1].t <= time) i++;
    const next = keys[i + 1] ?? null;
    return {i, key: keys[i], next, share: next ? clamp((time - keys[i].t) / Math.max(.001, next.t - keys[i].t)) : 0};
}

const apart = (a, b) => a && b ? Math.hypot(b.x - a.x, b.z - a.z) : 0;
const moves = (keys, i) => apart(keys[i], keys[i + 1]) > .05;

function place(keys, time) {
    const {i, key, next, share} = at(keys, time);
    const done = next ? glide(share, !moves(keys, i - 1), !moves(keys, i + 1)) : 0;
    return {i, done, x: next ? mix(key.x, next.x, done) : key.x, z: next ? mix(key.z, next.z, done) : key.z};
}

/** The shortest way round from one angle to another. */
export function turn(from, to, share) {
    const gap = ((to - from + Math.PI) % (2 * Math.PI) + 2 * Math.PI) % (2 * Math.PI) - Math.PI;
    return from + gap * share;
}

/** Angle 0 faces the front of the room, where the camera usually is. */
function facing(keys, i, here, camera) {
    for (let k = i; k >= 0; k--) {
        const way = keys[k].facing;
        if (way === 'camera') return Math.atan2(camera.x - here.x, camera.z - here.z);
        if (way === 'left') return -Math.PI / 2;
        if (way === 'right') return Math.PI / 2;
        if (way === 'away') return Math.PI;
        if (way === 'front') return 0;
        // "ahead" is the way they walk; standing still, they keep facing the way they did.
        if (moves(keys, k)) return Math.atan2(keys[k + 1].x - keys[k].x, keys[k + 1].z - keys[k].z);
    }
    return 0;
}

export function personAt(person, time, camera = {x: 0, z: 5}) {
    const keys = person.keys, here = place(keys, time), {i} = here;
    const speed = (() => {
        const a = place(keys, time - .02), b = place(keys, time + .02);
        return Math.hypot(b.x - a.x, b.z - a.z) / .04;
    })();
    let steps = 0;
    for (let k = 0; k <= i; k++) {
        const length = apart(keys[k], keys[k + 1]);
        const fast = length > 0 && length / Math.max(.001, keys[k + 1].t - keys[k].t) > RUNS_AT;
        steps += length * (k < i ? 1 : here.done) / (fast ? RUN : WALK);
    }
    // Nobody walks sitting down.
    const doing = k => keys[k].action === 'sit' && moves(keys, k) ? 'stand' : keys[k].action;
    const since = i > 0 ? ease((time - keys[i].t) / Math.min(TURN, Math.max(.05, (keys[i + 1]?.t ?? Infinity) - keys[i].t))) : 1;
    const now = facing(keys, i, here, camera);
    return {
        x: here.x, z: here.z, speed, steps, action: doing(i), before: doing(Math.max(0, i - 1)), since,
        turn: i > 0 ? turn(facing(keys, i - 1, here, camera), now, since) : now,
    };
}

export function cameraAt(camera, time) {
    const keys = camera.keys, {i, key, next, share} = at(keys, time);
    // A cut jumps: the shot before it holds still until then.
    if (!next || next.cut) return {x: key.x, y: key.y, z: key.z, lens: key.lens, look: key.look, then: key.look, share: 0};
    const gap = (a, b) => a && b && !b.cut && Math.hypot(b.x - a.x, b.y - a.y, b.z - a.z) > .02;
    const done = glide(share, !gap(keys[i - 1], key), !gap(next, keys[i + 2]));
    return {x: mix(key.x, next.x, done), y: mix(key.y, next.y, done), z: mix(key.z, next.z, done),
        lens: mix(key.lens, next.lens, done), look: key.look, then: next.look, share: done};
}

const REST = {lean: 0, nod: 0, legL: 0, legR: 0, kneeL: .04, kneeR: .04, armL: .04, armR: .04, outL: .1, outR: .1,
    elbowL: .18, elbowR: .18, waveR: 0, mouth: 0};

/** Joint angles for each thing a person can do. */
const ACTIONS = {
    stand: t => ({lean: .01 * Math.sin(t * 1.6), nod: .02 * Math.sin(t * .9)}),
    talk: t => ({lean: .02 * Math.sin(t * 1.3), nod: .07 * Math.sin(t * 2.7) + .03 * Math.sin(t * 5.1),
        armL: .3 + .15 * Math.sin(t * 2.1), armR: .4 + .22 * Math.sin(t * 2.9 + 1), elbowL: .9 + .3 * Math.sin(t * 2.3),
        elbowR: 1.1 + .4 * Math.sin(t * 3.1), mouth: Math.abs(Math.sin(t * 10) * Math.sin(t * 3.7 + .5))}),
    sit: t => ({lean: .04 + .01 * Math.sin(t * 1.5), legL: 1.5, legR: 1.5, kneeL: 1.5, kneeR: 1.5, armL: .55, armR: .55,
        elbowL: .85, elbowR: .85, nod: .02 * Math.sin(t)}),
    point: t => ({lean: .04, armR: 1.5 + .02 * Math.sin(t * 2), elbowR: .04, outR: .02}),
    wave: t => ({outR: 2.5, armR: 0, elbowR: .1, waveR: .45 * Math.sin(t * 9)}),
};

export function poseAt(person, time) {
    const from = {...REST, ...ACTIONS[person.before](time)}, to = {...REST, ...ACTIONS[person.action](time)}, pose = {};
    for (const joint of Object.keys(REST)) pose[joint] = mix(from[joint], to[joint], person.since);
    const going = clamp(person.speed / .9);
    if (going > 0) {
        const fast = clamp((person.speed - 1.8) / 1.4), p = person.steps * 2 * Math.PI, swing = mix(.46, .8, fast);
        const step = {legL: swing * Math.sin(p), legR: -swing * Math.sin(p),
            kneeL: .1 + mix(.75, 1.5, fast) * Math.max(0, Math.cos(p)), kneeR: .1 + mix(.75, 1.5, fast) * Math.max(0, -Math.cos(p))};
        for (const joint of Object.keys(step)) pose[joint] = mix(pose[joint], step[joint], going);
        // Hands busy with something keep doing it while walking.
        const free = 1 - Math.max(...[person.before, person.action].map((a, n) => (a === 'stand' || a === 'sit' ? 0 : 1)
            * (n ? person.since : 1 - person.since)));
        const arms = {armL: -swing * .8 * Math.sin(p), armR: swing * .8 * Math.sin(p), elbowL: mix(.3, 1.4, fast), elbowR: mix(.3, 1.4, fast)};
        for (const joint of Object.keys(arms)) pose[joint] = mix(pose[joint], arms[joint], going * free);
        pose.lean += going * mix(.05, .2, fast);
    }
    return pose;
}

/** Stretches or squeezes a whole scene to a new length. */
export function retime(scene, seconds) {
    const by = seconds / scene.seconds;
    for (const {keys} of [...scene.people, scene.camera]) for (const key of keys) key.t = Math.round(key.t * by * 100) / 100;
    scene.seconds = seconds;
}
