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

const MOVED = ['ride', 'drive']; // Carried along, not on their own feet.

/** Angle 0 faces the front of the place, where the camera usually is. */
function facing(keys, i, here, camera, others) {
    for (let k = i; k >= 0; k--) {
        const way = keys[k].facing;
        if (way === 'camera') return Math.atan2(camera.x - here.x, camera.z - here.z);
        if (way === 'other' && others.length) {
            const near = others.reduce((a, b) => apart(here, a) <= apart(here, b) ? a : b);
            if (apart(here, near) > .01) return Math.atan2(near.x - here.x, near.z - here.z);
        }
        if (way === 'left') return -Math.PI / 2;
        if (way === 'right') return Math.PI / 2;
        if (way === 'away') return Math.PI;
        if (way === 'front') return 0;
        // "ahead" is the way they walk; standing still, they keep facing the way they did.
        if (moves(keys, k)) return Math.atan2(keys[k + 1].x - keys[k].x, keys[k + 1].z - keys[k].z);
    }
    return 0;
}

/** @param others Where everybody else is, for facing them. */
export function personAt(person, time, camera = {x: 0, z: 5}, others = []) {
    const keys = person.keys, here = place(keys, time), {i} = here;
    const speed = (() => {
        const a = place(keys, time - .02), b = place(keys, time + .02);
        return Math.hypot(b.x - a.x, b.z - a.z) / .04;
    })();
    let steps = 0, travelled = 0;
    for (let k = 0; k <= i; k++) {
        const length = apart(keys[k], keys[k + 1]);
        const fast = length > 0 && length / Math.max(.001, keys[k + 1].t - keys[k].t) > RUNS_AT;
        travelled += length * (k < i ? 1 : here.done);
        steps += length * (k < i ? 1 : here.done) / (fast ? RUN : WALK);
    }
    // Nobody walks sitting down.
    const doing = k => !moves(keys, k) ? keys[k].action : {sit: 'stand', sit_talk: 'talk'}[keys[k].action] ?? keys[k].action;
    const since = i > 0 ? ease((time - keys[i].t) / Math.min(TURN, Math.max(.05, (keys[i + 1]?.t ?? Infinity) - keys[i].t))) : 1;
    const now = facing(keys, i, here, camera, others);
    return {
        x: here.x, z: here.z, speed, steps, travelled, action: doing(i), before: doing(Math.max(0, i - 1)), since,
        turn: i > 0 ? turn(facing(keys, i - 1, here, camera, others), now, since) : now,
    };
}

/** Where a person's bike or car is: under them, or where they got off, or waiting where they will get on. */
export function vehicleAt(person, time, action, camera, others) {
    const keys = person.keys, {i} = at(keys, time), rides = keys.map((key, k) => key.action === action ? k : -1).filter(k => k >= 0);
    if (!rides.length) return null;
    const k = rides.filter(n => n <= i).at(-1), moment = k === i ? time : k === undefined ? keys[rides[0]].t + TURN : keys[k + 1].t - .001;
    const now = personAt(person, moment, camera, others);
    return k === undefined ? {...now, x: keys[rides[0]].x, z: keys[rides[0]].z, tilt: 0} : {...now, tilt: k === i ? tiltAt(person, time, camera, others) : 0};
}

/** A bike leans into a bend, more the faster it goes. */
export function tiltAt(person, time, camera, others) {
    const a = personAt(person, time - .06, camera, others), b = personAt(person, time + .06, camera, others);
    return clamp(-turn(0, b.turn - a.turn, 1) / .12 * Math.min(b.speed, 12) * .035, -.6, .6);
}

export const whereAt = (person, time) => place(person.keys, time);

export function cameraAt(camera, time, people = []) {
    const keys = camera.keys, {i, key, next, share} = at(keys, time);
    // Following someone, the numbers are metres from them.
    const spot = k => {
        const who = people[k.follow];
        if (!who) return k;
        const them = place(who.keys, time);
        return {x: them.x + k.x, y: k.y, z: them.z + k.z};
    };
    const from = spot(key);
    // A cut jumps: the shot before it holds still until then.
    if (!next || next.cut) return {x: from.x, y: from.y, z: from.z, lens: key.lens, look: key, then: key, share: 0};
    const gap = (a, b) => a && b && !b.cut && (a.follow !== b.follow || Math.hypot(b.x - a.x, b.y - a.y, b.z - a.z) > .02);
    const done = glide(share, !gap(keys[i - 1], key), !gap(next, keys[i + 2])), to = spot(next);
    return {x: mix(from.x, to.x, done), y: mix(from.y, to.y, done), z: mix(from.z, to.z, done),
        lens: mix(key.lens, next.lens, done), look: key, then: next, share: done};
}

const REST = {lean: 0, nod: 0, legL: 0, legR: 0, kneeL: .04, kneeR: .04, armL: .04, armR: .04, outL: .1, outR: .1,
    elbowL: .18, elbowR: .18, waveR: 0, mouth: 0, seat: 0};

/** Joint angles for each thing a person can do. */
const ACTIONS = {
    stand: t => ({lean: .01 * Math.sin(t * 1.6), nod: .02 * Math.sin(t * .9)}),
    talk: t => ({lean: .02 * Math.sin(t * 1.3), nod: .07 * Math.sin(t * 2.7) + .03 * Math.sin(t * 5.1),
        armL: .3 + .15 * Math.sin(t * 2.1), armR: .4 + .22 * Math.sin(t * 2.9 + 1), elbowL: .9 + .3 * Math.sin(t * 2.3),
        elbowR: 1.1 + .4 * Math.sin(t * 3.1), mouth: Math.abs(Math.sin(t * 10) * Math.sin(t * 3.7 + .5))}),
    sit: t => ({lean: .04 + .01 * Math.sin(t * 1.5), legL: 1.5, legR: 1.5, kneeL: 1.5, kneeR: 1.5, armL: .55, armR: .55,
        elbowL: .85, elbowR: .85, nod: .02 * Math.sin(t)}),
    sit_talk: t => ({...ACTIONS.sit(t), nod: ACTIONS.talk(t).nod, mouth: ACTIONS.talk(t).mouth, armR: .6 + .18 * Math.sin(t * 2.9 + 1), elbowR: 1.1 + .3 * Math.sin(t * 3.1)}),
    carry: t => ({lean: -.03, armL: .55, armR: .55, elbowL: 1.05, elbowR: 1.05, outL: -.12, outR: -.12, nod: .12 + .02 * Math.sin(t)}),
    point: t => ({lean: .04, armR: 1.5 + .02 * Math.sin(t * 2), elbowR: .04, outR: .02}),
    crouch: t => ({lean: .5, nod: -.1, legL: 1.75, legR: .7, kneeL: 2.3, kneeR: 2, armL: .9, armR: .7, elbowL: .8, elbowR: .9, seat: .012 * Math.sin(t)}),
    cheer: t => ({lean: -.06, armL: 2.7 + .2 * Math.sin(t * 9), armR: 2.7 + .2 * Math.sin(t * 9 + .7), elbowL: .3, elbowR: .3, outL: .3, outR: .3,
        kneeL: .12 + .1 * Math.sin(t * 9), kneeR: .12 + .1 * Math.sin(t * 9), mouth: .8}),
    phone: t => ({nod: .06 + .03 * Math.sin(t * 1.3), armR: .75, outR: .35, elbowR: 2.45, armL: .1, mouth: .5 * Math.abs(Math.sin(t * 8) * Math.sin(t * 2.1))}),
    ride: t => ({lean: .38, nod: -.05, legL: 1.15, legR: 1.15, kneeL: 1.45, kneeR: 1.45, armL: 1.15, armR: 1.15, elbowL: .35, elbowR: .35, outL: .28, outR: .28,
        seat: .92 + .006 * Math.sin(t * 23)}),
    drive: t => ({lean: -.12, legL: 1.35, legR: 1.35, kneeL: .7, kneeR: .7, armL: 1.1, armR: 1.1, elbowL: .35, elbowR: .35, nod: .03 * Math.sin(t), seat: .55}),
    wave: t => ({outR: 2.5, armR: 0, elbowR: .1, waveR: .45 * Math.sin(t * 9)}),
};

export function poseAt(person, time) {
    const from = {...REST, ...ACTIONS[person.before](time)}, to = {...REST, ...ACTIONS[person.action](time)}, pose = {};
    for (const joint of Object.keys(REST)) pose[joint] = mix(from[joint], to[joint], person.since);
    const carried = MOVED.includes(person.action) ? person.since : MOVED.includes(person.before) ? 1 - person.since : 0;
    const going = clamp(person.speed / .9) * (1 - carried);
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
