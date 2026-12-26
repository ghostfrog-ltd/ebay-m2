// node --test app/code/GhostFrog/YoutubeStudio/Test/Js/motion.test.mjs
import assert from 'node:assert/strict';
import test from 'node:test';
import {cameraAt, glide, personAt, poseAt, retime, turn} from '../../view/adminhtml/web/js/scene/motion.js';

const key = (t, x, z, more = {}) => ({t, x, z, action: 'stand', facing: 'ahead', ...more});
const near = (a, b, by = .001) => assert.ok(Math.abs(a - b) <= by, `${a} is not ${b}`);

test('people are on their mark at each moment, and stay after the last', () => {
    const person = {keys: [key(0, -2, 0), key(2, 0, 0), key(4, 0, 3)]};
    for (const [t, x, z] of [[0, -2, 0], [2, 0, 0], [4, 0, 3], [9, 0, 3]]) {
        const now = personAt(person, t);
        near(now.x, x); near(now.z, z);
    }
    near(personAt(person, 9).speed, 0);
});
test('nobody jumps: movement is smooth through every moment', () => {
    const person = {keys: [key(0, -2, 0), key(1, 0, 0), key(2.5, 1, 2), key(4, 1, 2)]};
    let last = personAt(person, 0);
    for (let t = .01; t < 5; t += .01) {
        const now = personAt(person, t);
        assert.ok(Math.hypot(now.x - last.x, now.z - last.z) < .05, `jump at ${t}`);
        assert.ok(Math.abs(turn(0, now.turn - last.turn, 1)) < .2, `spin at ${t}`);
        assert.ok(now.steps >= last.steps - 1e-9, `steps back at ${t}`);
        last = now;
    }
});
test('glide starts at 0, ends at 1 and never goes back', () => {
    for (const [a, b] of [[true, true], [true, false], [false, true], [false, false]]) {
        near(glide(0, a, b), 0); near(glide(1, a, b), 1);
        for (let u = 0; u < 1; u += .01) assert.ok(glide(u + .01, a, b) >= glide(u, a, b));
    }
});
test('facing: the way they walk, then the camera', () => {
    const person = {keys: [key(0, -2, 0), key(2, 0, 0, {facing: 'camera'})]};
    near(personAt(person, 1).turn, Math.PI / 2);
    near(personAt(person, 3, {x: 0, z: 4}).turn, 0);
});
test('turns go the short way round', () => near(turn(3, -3, .5), Math.PI, .01));
test('nobody walks sitting down, and they sit once there', () => {
    const person = {keys: [key(0, 0, 0, {action: 'sit'}), key(2, 1, 0, {action: 'sit'})]};
    assert.equal(personAt(person, 1).action, 'stand');
    assert.equal(personAt(person, 3).action, 'sit');
    near(poseAt(personAt(person, 3), 3).kneeL, 1.5);
});
test('the camera glides, or holds and then cuts', () => {
    const at = (t, x, more = {}) => ({t, x, y: 1, z: 3, lens: 35, look: 'face', ...more});
    near(cameraAt({keys: [at(0, 0), at(2, 2)]}, 1).x, 1);
    const cut = {keys: [at(0, 0), at(2, 2, {cut: true})]};
    near(cameraAt(cut, 1.99).x, 0); near(cameraAt(cut, 2).x, 2);
});
test('a new length moves every moment with it', () => {
    const scene = {seconds: 4, people: [{keys: [key(0, 0, 0), key(2, 1, 0)]}], camera: {keys: [{t: 0}, {t: 4}]}};
    retime(scene, 6);
    assert.deepEqual([scene.people[0].keys[1].t, scene.camera.keys[1].t, scene.seconds], [3, 6, 6]);
});
