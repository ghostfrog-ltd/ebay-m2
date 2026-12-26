/** Builds the place, the things in it and the people out of simple shapes, and draws them at any moment. */
import * as THREE from '../lib/three.module.js';
import {cameraAt, personAt, poseAt, tiltAt, vehicleAt, whereAt} from './motion.js';

const THIGH = .44, SHIN = .44, SOLE = .07, WHEEL = .32;
const steps = new THREE.DataTexture(new Uint8Array([120, 190, 255]), 3, 1, THREE.RedFormat);
steps.needsUpdate = true;
const paint = colour => new THREE.MeshToonMaterial({color: colour, gradientMap: steps});
const glowing = colour => new THREE.MeshBasicMaterial({color: colour});

function solid(shape, material, x = 0, y = 0, z = 0) {
    const mesh = new THREE.Mesh(shape, material);
    mesh.position.set(x, y, z);
    mesh.castShadow = mesh.receiveShadow = true;
    return mesh;
}
const box = (w, h, d, material, x = 0, y = 0, z = 0) => solid(new THREE.BoxGeometry(w, h, d), material, x, y, z);
const tube = (top, bottom, h, material, x = 0, y = 0, z = 0) => solid(new THREE.CylinderGeometry(top, bottom, h, 18), material, x, y, z);
const group = (...parts) => { const all = new THREE.Group(); all.add(...parts); return all; };
/** The same every time, so a clip never differs from what was seen. */
const chance = n => { const x = Math.sin(n * 127.1 + 11.7) * 43758.5453; return x - Math.floor(x); };

/* People */

/** A limb hanging down from where it joins. */
function limb(parent, length, radius, material, x, y) {
    const joint = new THREE.Group();
    joint.position.set(x, y, 0);
    joint.add(solid(new THREE.CapsuleGeometry(radius, length - radius, 6, 14), material, 0, -length / 2));
    parent.add(joint);
    return joint;
}

const crop = hair => solid(new THREE.SphereGeometry(.122, 24, 12, 0, Math.PI * 2, 0, 1.35).scale(.95, 1.1, 1.02).rotateX(-.35), hair, 0, .125, -.008);
const HAIR = {
    short: hair => [crop(hair)],
    long: hair => [crop(hair), solid(new THREE.CapsuleGeometry(.105, .2, 6, 16).scale(1.12, 1, .5), hair, 0, .02, -.075)],
    tied: hair => [crop(hair), solid(new THREE.SphereGeometry(.052, 14, 12), hair, 0, .08, -.145)],
    bald: () => [],
    cap: hair => [crop(hair), box(.15, .016, .12, hair, 0, .185, .13)],
    helmet: hair => [solid(new THREE.SphereGeometry(.155, 26, 18, .62 + Math.PI / 2, Math.PI * 2 - 1.24).scale(1, 1.12, 1.06), hair, 0, .11, 0),
        solid(new THREE.SphereGeometry(.156, 26, 10, 0, Math.PI * 2, 0, .85).scale(1, 1.12, 1.06), hair, 0, .11, 0)],
};

class Person {
    constructor(data) {
        this.data = data;
        const skin = paint(data.skin), top = paint(data.top), legs = paint(data.trousers), hair = paint(data.hair), dark = paint('#1d1b1a');
        this.root = new THREE.Group();
        this.root.scale.setScalar(data.height / 1.75);
        this.hips = group(solid(new THREE.CapsuleGeometry(.12, .1, 6, 14).rotateZ(Math.PI / 2), legs));
        this.root.add(this.hips);
        this.body = group(solid(new THREE.CapsuleGeometry(.15, .26, 8, 18).scale(1.15, 1, .78), top, 0, .29), tube(.05, .055, .12, skin, 0, .58));
        this.hips.add(this.body);
        this.head = group(solid(new THREE.SphereGeometry(.115, 24, 18).scale(.92, 1.14, 1), skin, 0, .11),
            ...HAIR[data.hairstyle](hair),
            solid(new THREE.ConeGeometry(.018, .045, 10).rotateX(Math.PI / 2), skin, 0, .1, .122));
        this.head.position.set(0, .62, 0);
        this.body.add(this.head);
        for (const side of [-1, 1]) this.head.add(solid(new THREE.SphereGeometry(.0125, 10, 8), dark, side * .04, .13, .1));
        this.mouth = solid(new THREE.SphereGeometry(.024, 12, 8).scale(1, 1, .4), dark, 0, .047, .102);
        this.head.add(this.mouth);
        const part = this.part = {};
        for (const [name, side] of [['L', 1], ['R', -1]]) {
            part['leg' + name] = limb(this.hips, THIGH, .075, legs, side * .09, 0);
            part['knee' + name] = limb(part['leg' + name], SHIN, .058, legs, 0, -THIGH);
            part['knee' + name].add(box(.09, .07, .24, dark, 0, -SHIN - .03, .05));
            part['arm' + name] = limb(this.body, .29, .048, top, side * .192, .465);
            part['elbow' + name] = limb(part['arm' + name], .25, .04, skin, 0, -.29);
            part['elbow' + name].add(solid(new THREE.SphereGeometry(.05, 12, 10), skin, 0, -.28));
        }
        this.phone = box(.02, .14, .07, dark, 0, -.31, .02);
        part.elbowR.add(this.phone);
        this.parcel = box(.34, .2, .24, paint('#b98d5a'), 0, .27, .36);
        this.body.add(this.parcel);
        // Something to sit on when there is no seat there.
        this.stool = group(tube(.19, .19, .05, paint('#8a6a4a'), 0, .4), tube(.03, .14, .38, paint('#8a6a4a'), 0, .19));
        this.vehicles = {ride: motorbike('#c8a21c'), drive: car('#a33a2e')};
        const does = data.keys.map(key => key.action);
        this.extras = [this.stool, ...Object.entries(this.vehicles).filter(([action]) => does.includes(action)).map(([, item]) => item)];
    }

    draw(time, camera, seats, others) {
        const now = personAt(this.data, time, camera, others), pose = poseAt(now, time), part = this.part;
        const riding = now.action === 'ride' ? tiltAt(this.data, time, camera, others) : 0;
        this.root.position.set(now.x, 0, now.z);
        this.root.rotation.set(0, now.turn, riding);
        for (const [name, side] of [['L', 1], ['R', -1]]) {
            part['leg' + name].rotation.x = -pose['leg' + name];
            part['knee' + name].rotation.x = pose['knee' + name];
            part['arm' + name].rotation.set(-pose['arm' + name], 0, side * pose['out' + name]);
            part['elbow' + name].rotation.set(-pose['elbow' + name], 0, name === 'R' ? pose.waveR : 0);
        }
        // The hips ride at the height that keeps the lower foot on the floor, or on the seat they are carried by.
        const reach = side => THIGH * Math.cos(pose['leg' + side]) + SHIN * Math.cos(pose['leg' + side] - pose['knee' + side]);
        this.hips.position.y = Math.max(Math.max(reach('L'), reach('R')) + SOLE, pose.seat / this.root.scale.y);
        this.body.rotation.x = pose.lean;
        this.head.rotation.x = pose.nod - pose.lean;
        this.mouth.scale.y = .22 + pose.mouth * .9;
        this.phone.visible = now.action === 'phone';
        this.parcel.visible = now.action === 'carry';
        const sits = this.data.keys.find(key => key.action.startsWith('sit') && Math.hypot(key.x - now.x, key.z - now.z) < .8);
        this.stool.visible = !!sits && !seats.some(seat => Math.hypot(seat.x - sits.x, seat.z - sits.z) < 1.1);
        if (sits) this.stool.position.set(sits.x, 0, sits.z);
        for (const [action, item] of Object.entries(this.vehicles)) {
            const where = vehicleAt(this.data, time, action, camera, others);
            if (!where) continue;
            item.position.set(where.x, 0, where.z);
            item.rotation.set(0, where.turn, action === 'ride' ? where.tilt : 0);
            for (const wheel of item.userData.wheels) wheel.rotation.x = where.travelled / WHEEL;
        }
    }

    /** Where the camera looks when it watches this person. */
    spot(what) {
        this.root.updateMatrixWorld(true);
        return (what === 'face' ? this.head : this.body).localToWorld(new THREE.Vector3(0, what === 'face' ? .09 : .15, 0));
    }
}

/* Things */

const wood = paint('#9c7450'), metal = paint('#55585c'), rubber = paint('#1b1b1d'), glass = paint('#8fb2c4');

function wheel(x, z, width) {
    const tyre = solid(new THREE.CylinderGeometry(WHEEL, WHEEL, width, 24).rotateZ(Math.PI / 2), rubber), spokes = box(width + .01, WHEEL * 1.5, .06, metal);
    const all = group(tyre, spokes);
    all.position.set(x, WHEEL, z);
    return all;
}

/** Both face the way they go, towards the viewer. */
function motorbike(colour) {
    const body = paint(colour), wheels = [wheel(0, .72, .12), wheel(0, -.72, .14)], bar = (a, b, r) => {
        const from = new THREE.Vector3(...a), to = new THREE.Vector3(...b), rod = tube(r, r, from.distanceTo(to), metal);
        rod.position.copy(from).lerp(to, .5);
        rod.quaternion.setFromUnitVectors(new THREE.Vector3(0, 1, 0), to.sub(from).normalize());
        return rod;
    };
    const lamp = solid(new THREE.SphereGeometry(.09, 16, 12), glowing('#fff6d8'), 0, .92, .56), tail = box(.12, .05, .03, glowing('#ff3a2a'), 0, .76, -.68);
    const bike = group(...wheels, bar([0, .32, .72], [0, 1, .42], .035), bar([0, .32, -.72], [0, .55, -.1], .04), box(.24, .34, .4, metal, 0, .5, .05),
        solid(new THREE.SphereGeometry(.2, 18, 14).scale(.75, .7, 1.35), body, 0, .84, .16), box(.24, .09, .62, rubber, 0, .8, -.36),
        bar([-.34, 1.04, .34], [.34, 1.04, .34], .02), bar([.14, .34, -.2], [.16, .42, -.8], .04), lamp, tail);
    bike.userData.wheels = wheels;
    return bike;
}

function car(colour) {
    const body = paint(colour), wheels = [[-.78, 1.3], [.78, 1.3], [-.78, -1.3], [.78, -1.3]].map(([x, z]) => wheel(x, z, .2));
    const parts = [box(1.7, .5, 4.2, body, 0, .58), box(1.5, .06, 1.7, body, 0, 1.38, -.3), box(1.6, .1, 4.3, metal, 0, .36)];
    for (const x of [-.72, .72]) for (const z of [.52, -1.12]) parts.push(box(.06, .56, .08, body, x, 1.1, z));
    // Open windows, so whoever drives can be seen.
    parts.push(box(1.44, .42, .02, glass, 0, 1.12, -1.14));
    for (const x of [-.6, .6]) parts.push(box(.3, .14, .04, glowing('#fff6d8'), x, .66, 2.1), box(.3, .12, .04, glowing('#d42a1e'), x, .68, -2.1));
    const all = group(...parts, ...wheels);
    all.userData.wheels = wheels;
    return all;
}

const legs = (w, d, h, thick) => [[-1, -1], [1, -1], [-1, 1], [1, 1]].map(([x, z]) => box(thick, h, thick, wood, x * w, h / 2, z * d));
const THINGS = {
    block: item => [box(item.width, item.height, item.depth, item.material('#a9a49a'), 0, item.height / 2)],
    cylinder: item => [solid(new THREE.CylinderGeometry(.5, .5, 1, 28).scale(item.width, item.height, item.depth), item.material('#a9a49a'), 0, item.height / 2)],
    ball: item => [solid(new THREE.SphereGeometry(.5, 28, 20).scale(item.width, item.height, item.depth), item.material('#a9a49a'), 0, item.height / 2)],
    table: () => [box(1.3, .06, .75, wood, 0, .72), ...legs(.58, .31, .7, .06)],
    chair: () => [box(.46, .05, .46, wood, 0, .42), box(.46, .5, .05, wood, 0, .68, -.21), ...legs(.2, .2, .4, .045)],
    sofa: item => { const cloth = item.material('#6d7f73'); return [box(1.8, .42, .8, cloth, 0, .21), box(1.8, .45, .2, cloth, 0, .6, -.32), box(.2, .6, .8, cloth, -.9, .3), box(.2, .6, .8, cloth, .9, .3)]; },
    bed: item => [box(1.5, .3, 2, wood, 0, .15), box(1.44, .2, 1.94, paint('#efece4'), 0, .4), box(1.48, .08, 1.3, item.material('#5b7a9a'), 0, .5, .33),
        box(1.1, .12, .4, paint('#ffffff'), 0, .55, -.7), box(1.5, .9, .06, wood, 0, .45, -1)],
    lamp: () => [tube(.14, .16, .03, metal, 0, .015), tube(.015, .015, 1.4, metal, 0, .7), tube(.13, .22, .28, glowing('#f6dfa4'), 0, 1.5)],
    shelf: () => [box(.9, 1.8, .03, wood, 0, .9, -.15), ...[.03, .48, .93, 1.38, 1.79].map(y => box(.9, .03, .32, wood, 0, y)),
        box(.03, 1.8, .32, wood, -.45, .9), box(.03, 1.8, .32, wood, .45, .9), box(.3, .26, .2, paint('#6d7f73'), -.2, .63), box(.22, .3, .2, metal, .2, 1.1)],
    bench: () => [box(1.6, .06, .42, wood, 0, .44), box(1.6, .4, .05, wood, 0, .7, -.2), box(.06, .44, .4, metal, -.65, .22), box(.06, .44, .4, metal, .65, .22)],
    tree: () => [tube(.12, .2, 2.2, paint('#6b4e36'), 0, 1.1), ...[[0, 3.4, 0, 1.4], [.8, 2.9, .3, .9], [-.7, 3, -.3, 1]].map(([x, y, z, r]) =>
        solid(new THREE.IcosahedronGeometry(r, 1), paint('#5d8a4c'), x, y, z))],
    car: item => [car(item.colour || '#4a6d8c')],
    motorbike: item => [motorbike(item.colour || '#8c2f2f')],
};

/* Places */

const SKIES = {
    day: {sky: '#b9d9ea', above: '#ffffff', below: '#b59f88', fill: 1.7, sun: '#fff3dc', strength: 2.1},
    evening: {sky: '#e2a27c', above: '#ffd9c0', below: '#6d5a6e', fill: 1.15, sun: '#ffa765', strength: 2, face: .5},
    night: {sky: '#141b2b', above: '#a9b6d8', below: '#4a4552', fill: 1, sun: '#9db4ff', strength: .6, face: .8},
};

function picture(width, height, draw) {
    const canvas = Object.assign(document.createElement('canvas'), {width, height});
    draw(canvas.getContext('2d'));
    const texture = new THREE.CanvasTexture(canvas);
    texture.wrapS = texture.wrapT = THREE.RepeatWrapping;
    texture.colorSpace = THREE.SRGBColorSpace;
    texture.anisotropy = 8;
    return texture;
}

function boards() {
    return picture(256, 256, pen => {
        for (let i = 0; i < 4; i++) {
            pen.fillStyle = ['#b8936a', '#b08a62', '#bd9970', '#b48e66'][i];
            pen.fillRect(i * 64, 0, 64, 256);
            pen.fillStyle = '#8d6b48';
            pen.fillRect(i * 64, 0, 2, 256);
            pen.fillRect(i * 64, (i * 97) % 256, 64, 2);
        }
    });
}

function flat(w, d, material, x, y, z) {
    const mesh = new THREE.Mesh(new THREE.PlaneGeometry(w, d).rotateX(-Math.PI / 2), material);
    mesh.position.set(x, y, z);
    mesh.receiveShadow = true;
    return mesh;
}

const PLACES = {
    room({room: {width, depth, height, wall}, light}) {
        const all = new THREE.Group(), walls = paint(wall), trim = paint('#f4f1ea');
        // Each wall only shows from inside, so a camera standing outside looks straight through it.
        const side = (w, h, material, x, y, z, rx, ry) => {
            const mesh = new THREE.Mesh(new THREE.PlaneGeometry(w, h), material);
            mesh.position.set(x, y, z);
            mesh.rotation.set(rx, ry, 0);
            mesh.receiveShadow = true;
            all.add(mesh);
        };
        const floor = boards();
        floor.repeat.set(width / 1.2, depth / 1.2);
        side(width, depth, new THREE.MeshToonMaterial({map: floor, gradientMap: steps}), 0, 0, 0, -Math.PI / 2, 0);
        side(width, depth, glowing({day: '#e9e6de', evening: '#c9b3a4', night: '#4b4d58'}[light]), 0, height, 0, Math.PI / 2, 0);
        side(width, height, walls, 0, height / 2, -depth / 2, 0, 0);
        side(width, height, walls, 0, height / 2, depth / 2, 0, Math.PI);
        side(depth, height, walls, -width / 2, height / 2, 0, 0, Math.PI / 2);
        side(depth, height, walls, width / 2, height / 2, 0, 0, -Math.PI / 2);
        all.add(box(width, .1, .02, trim, 0, .05, -depth / 2 + .01));
        for (const x of [-1, 1]) all.add(box(.02, .1, depth, trim, x * (width / 2 - .01), .05, 0));
        const back = -depth / 2 + .02;
        all.add(box(1.3, 1.2, .03, trim, width * .2, 1.55, back), box(1.16, 1.06, .04, glowing(SKIES[light].sky), width * .2, 1.55, back), box(.05, 1.06, .06, trim, width * .2, 1.55, back),
            box(.04, 2.08, .98, trim, -width / 2 + .02, 1.04, -depth * .2), box(.06, 2, .86, paint('#7d5a3c'), -width / 2 + .02, 1, -depth * .2),
            solid(new THREE.SphereGeometry(.035, 12, 10), metal, -width / 2 + .08, 1, -depth * .2 + .34));
        return all;
    },
    street({light, rain}) {
        const dark = light !== 'day', road = paint(rain ? '#33363c' : '#4b4d52'), path = paint(rain ? '#6b6c70' : '#96948e'), line = paint('#d8d5c8');
        const all = group(flat(7, 105, road, 0, 0, -7.5), box(2, .12, 105, path, -4.5, .02, -7.5), box(2, .12, 105, path, 4.5, .02, -7.5));
        for (let z = -58; z < 45; z += 4) all.add(flat(.14, 1.8, line, 0, .01, z));
        for (const side of [-1, 1]) {
            for (let n = 0, z = -60; z < 44; n++) {
                const seed = n * 7 + (side > 0 ? 100 : 0), long = 7 + Math.floor(chance(seed) * 5), high = 7 + Math.floor(chance(seed + 1) * 4) * 2.6;
                const colour = ['#a5765c', '#8d8577', '#b09a7c', '#77808a', '#96685a'][Math.floor(chance(seed + 2) * 5)];
                const front = picture(256, 256, pen => {
                    pen.fillStyle = colour;
                    pen.fillRect(0, 0, 256, 256);
                    for (let w = 0; w < 4; w++) {
                        pen.fillStyle = '#e6dfd0';
                        pen.fillRect(w * 128 % 256 + 34, w < 2 ? 36 : 164, 60, 72);
                        pen.fillStyle = dark && chance(seed + w + 3) > .45 ? '#ffd98a' : dark ? '#1f2735' : '#8fb0c2';
                        pen.fillRect(w * 128 % 256 + 39, w < 2 ? 41 : 169, 50, 62);
                    }
                });
                front.repeat.set(Math.round(long / 4), Math.round(high / 5.2));
                const wall = new THREE.MeshToonMaterial({map: front, gradientMap: steps, ...(dark ? {emissive: '#ffffff', emissiveMap: front, emissiveIntensity: .28} : {})});
                all.add(solid(new THREE.BoxGeometry(6, high, long - .05), [wall, wall, metal, metal, wall, wall], side * 8.5, high / 2, z + long / 2));
                // Shop signs, which light up after dark.
                if (chance(seed + 9) > .4) {
                    const sign = ['#ff4f8b', '#35d0e6', '#ffb02e', '#7be35a'][Math.floor(chance(seed + 10) * 4)];
                    all.add(box(.12, .5, long * .55, dark ? glowing(sign) : paint(sign), side * 5.42, 3.1, z + long / 2));
                }
                z += long;
            }
            for (let z = -56; z < 44; z += 12) {
                all.add(tube(.05, .07, 4.6, metal, side * 4.4, 2.3, z), box(1, .06, .1, metal, side * 3.95, 4.6, z), box(.5, .08, .2, dark ? glowing('#ffe2a8') : metal, side * 3.6, 4.54, z));
                if (dark && Math.abs(z + 2) < 22) {
                    const bulb = new THREE.PointLight('#ffd08a', 30, 13);
                    bulb.position.set(side * 3.6, 4.3, z);
                    all.add(bulb);
                }
            }
        }
        return all;
    },
    outside() {
        const all = group(flat(200, 200, paint('#87a866'), 0, 0, 0));
        for (let n = 0; n < 46; n++) {
            const angle = chance(n) * Math.PI * 2, far = 14 + chance(n + 50) * 40, tree = group(...THINGS.tree());
            tree.position.set(Math.sin(angle) * far, 0, Math.cos(angle) * far);
            tree.scale.setScalar(.8 + chance(n + 90) * .8);
            // Not where the camera usually stands.
            if (Math.abs(tree.position.x) > 6 || tree.position.z < 0) all.add(tree);
        }
        return all;
    },
};

const DROPS = 1400;
function rainfall() {
    const shape = new THREE.BufferGeometry();
    shape.setAttribute('position', new THREE.BufferAttribute(new Float32Array(DROPS * 6), 3));
    const all = new THREE.LineSegments(shape, new THREE.LineBasicMaterial({color: '#c9dcec', transparent: true, opacity: .5}));
    all.frustumCulled = false;
    return all;
}

export class Stage {
    constructor(canvas) {
        this.renderer = new THREE.WebGLRenderer({canvas, antialias: true});
        this.renderer.shadowMap.enabled = true;
        this.camera = new THREE.PerspectiveCamera(50, 9 / 16, .05, 160);
    }

    /** Pixels, whatever the size on the page. */
    size(width, height) {
        this.renderer.setPixelRatio(1);
        this.renderer.setSize(width, height, false);
        this.camera.aspect = width / height;
    }

    /** Builds everything again. Quick enough to do on every change. */
    load(data) {
        this.scene?.traverse(item => {
            item.geometry?.dispose();
            for (const material of [item.material ?? []].flat()) material.map?.dispose();
            if (item.isLight) item.dispose();
        });
        this.data = data;
        const scene = this.scene = new THREE.Scene(), sky = SKIES[data.light], indoors = data.place === 'room';
        scene.background = new THREE.Color(indoors ? '#20242a' : sky.sky);
        if (!indoors) scene.fog = new THREE.Fog(sky.sky, 25, data.rain ? 70 : 110);
        const sun = this.sun = new THREE.DirectionalLight(sky.sun, sky.strength), reach = indoors ? Math.max(data.room.width, data.room.depth) : 14;
        sun.castShadow = true;
        sun.shadow.mapSize.set(2048, 2048);
        sun.shadow.normalBias = .03;
        Object.assign(sun.shadow.camera, {left: -reach, right: reach, top: reach, bottom: -reach, near: .1, far: 60});
        // Sunlight from over the viewer's shoulder. Indoors it comes through the ceiling, which casts no shadow.
        this.from = indoors ? new THREE.Vector3(data.room.width * .3, data.room.height + 2, data.room.depth * .45) : new THREE.Vector3(5, data.light === 'evening' ? 6 : 13, 9);
        scene.add(new THREE.HemisphereLight(sky.above, sky.below, sky.fill), sun, sun.target, PLACES[data.place](data));
        for (const item of data.things) {
            const material = usual => (item.glow ? glowing : paint)(item.colour || usual), thing = group(...THINGS[item.kind]({...item, material}));
            thing.position.set(item.x, item.y, item.z);
            thing.rotation.y = item.turn * Math.PI / 180;
            if (item.kind === 'lamp' && data.light !== 'day') {
                const bulb = new THREE.PointLight('#ffcf8a', 4.5, 8);
                bulb.position.set(0, 1.55, .3);
                thing.add(bulb);
            }
            scene.add(thing);
        }
        // After dark a soft light comes from the camera, as on a film set, or faces would be lost.
        this.face = new THREE.DirectionalLight('#ffe9d2', sky.face ?? 0);
        scene.add(this.face, this.face.target);
        this.people = data.people.map(person => new Person(person));
        for (const person of this.people) scene.add(person.root, ...person.extras);
        this.rain = data.rain && !indoors ? rainfall() : null;
        if (this.rain) scene.add(this.rain);
    }

    look(key) {
        const {people} = this;
        if (key.look === 'point' || !people.length) return new THREE.Vector3(key.lookX, key.lookY, key.lookZ);
        if (key.look === 'everyone') return people.reduce((sum, person) => sum.add(person.spot('body')), new THREE.Vector3()).divideScalar(people.length);
        return (people[key.who] ?? people[0]).spot(key.look);
    }

    draw(time) {
        const {data, people, camera} = this, view = cameraAt(data.camera, time, data.people), seats = data.things.filter(item => ['chair', 'sofa', 'bench', 'bed'].includes(item.kind));
        const places = data.people.map(person => whereAt(person, time));
        people.forEach((person, i) => person.draw(time, view, seats, places.filter((_, k) => k !== i)));
        camera.position.set(view.x, view.y, view.z);
        const target = this.look(view.look).lerp(this.look(view.then), view.share);
        camera.lookAt(target);
        this.face.position.set(view.x, view.y + 1, view.z);
        this.face.target.position.copy(target);
        // Lenses as on a full-frame camera, held upright for an upright picture.
        camera.fov = 2 * Math.atan((data.wide ? 12 : 18) / view.lens) * 180 / Math.PI;
        camera.updateProjectionMatrix();
        // Outdoors the shadows go with the action, in whole steps so they do not shimmer.
        const middle = data.place === 'room' || !places.length ? {x: 0, z: 0} : {x: Math.round(places[0].x), z: Math.round(places[0].z)};
        this.sun.target.position.set(middle.x, 0, middle.z);
        this.sun.position.copy(this.from).add(this.sun.target.position);
        if (this.rain) {
            const drops = this.rain.geometry.attributes.position, wrap = (value, size) => (value % size + size) % size - size / 2;
            for (let n = 0; n < DROPS; n++) {
                const x = view.x + wrap(chance(n) * 24 - view.x, 24), z = view.z + wrap(chance(n + 5000) * 24 - view.z, 24), y = ((chance(n + 9000) * 10 - time * 9) % 10 + 10) % 10;
                drops.setXYZ(n * 2, x, y, z);
                drops.setXYZ(n * 2 + 1, x + .02, y + .28, z);
            }
            drops.needsUpdate = true;
        }
        this.renderer.render(this.scene, camera);
    }
}
