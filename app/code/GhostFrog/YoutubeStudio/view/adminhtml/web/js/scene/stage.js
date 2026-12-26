/** Builds the room and the people out of simple shapes and draws them at any moment. */
import * as THREE from '../lib/three.module.js';
import {cameraAt, personAt, poseAt} from './motion.js';

const THIGH = .44, SHIN = .44, SOLE = .07;
const steps = new THREE.DataTexture(new Uint8Array([120, 190, 255]), 3, 1, THREE.RedFormat);
steps.needsUpdate = true;
const paint = colour => new THREE.MeshToonMaterial({color: colour, gradientMap: steps});

function solid(shape, material, x = 0, y = 0, z = 0) {
    const mesh = new THREE.Mesh(shape, material);
    mesh.position.set(x, y, z);
    mesh.castShadow = mesh.receiveShadow = true;
    return mesh;
}
const box = (w, h, d, material, x, y, z) => solid(new THREE.BoxGeometry(w, h, d), material, x, y, z);
/** A limb hanging down from where it joins. */
function limb(parent, length, radius, material, x, y, z = 0) {
    const joint = new THREE.Group();
    joint.position.set(x, y, z);
    joint.add(solid(new THREE.CapsuleGeometry(radius, length - radius, 6, 14), material, 0, -length / 2));
    parent.add(joint);
    return joint;
}

class Person {
    constructor(data) {
        this.data = data;
        const skin = paint('#d9a985'), top = paint(data.colour), legs = paint('#34383f'), dark = paint('#1d1b1a');
        this.root = new THREE.Group();
        this.root.scale.setScalar(data.height / 1.75);
        this.hips = new THREE.Group();
        this.root.add(this.hips);
        this.hips.add(solid(new THREE.CapsuleGeometry(.12, .1, 6, 14).rotateZ(Math.PI / 2), legs));
        this.body = new THREE.Group();
        this.hips.add(this.body);
        this.body.add(solid(new THREE.CapsuleGeometry(.15, .26, 8, 18).scale(1.15, 1, .78), top, 0, .29));
        this.body.add(solid(new THREE.CylinderGeometry(.05, .055, .12, 12), skin, 0, .58));
        this.head = new THREE.Group();
        this.head.position.set(0, .62, 0);
        this.body.add(this.head);
        this.head.add(solid(new THREE.SphereGeometry(.115, 24, 18).scale(.92, 1.14, 1), skin, 0, .11));
        this.head.add(solid(new THREE.SphereGeometry(.122, 24, 12, 0, Math.PI * 2, 0, 1.35).scale(.95, 1.1, 1.02).rotateX(-.35), dark, 0, .125, -.008));
        this.head.add(solid(new THREE.ConeGeometry(.018, .045, 10).rotateX(Math.PI / 2), skin, 0, .1, .122));
        for (const side of [-1, 1]) this.head.add(solid(new THREE.SphereGeometry(.0125, 10, 8), dark, side * .04, .13, .1));
        this.mouth = solid(new THREE.SphereGeometry(.024, 12, 8).scale(1, 1, .4), dark, 0, .047, .102);
        this.head.add(this.mouth);
        const part = {};
        for (const [name, side] of [['L', 1], ['R', -1]]) {
            part['leg' + name] = limb(this.hips, THIGH, .075, legs, side * .09, 0);
            part['knee' + name] = limb(part['leg' + name], SHIN, .058, legs, 0, -THIGH);
            part['knee' + name].add(box(.09, .07, .24, dark, 0, -SHIN - .03, .05));
            part['arm' + name] = limb(this.body, .29, .048, top, side * .192, .465);
            part['elbow' + name] = limb(part['arm' + name], .25, .04, skin, 0, -.29);
            part['elbow' + name].add(solid(new THREE.SphereGeometry(.05, 12, 10), skin, 0, -.28));
        }
        this.part = part;
        // Something to sit on when there is no seat there.
        this.stool = new THREE.Group();
        this.stool.add(solid(new THREE.CylinderGeometry(.19, .19, .05, 20), paint('#8a6a4a'), 0, .4));
        this.stool.add(solid(new THREE.CylinderGeometry(.03, .14, .38, 12), paint('#8a6a4a'), 0, .19));
    }

    draw(time, camera, seats) {
        const now = personAt(this.data, time, camera), pose = poseAt(now, time), part = this.part;
        this.root.position.set(now.x, 0, now.z);
        this.root.rotation.y = now.turn;
        for (const [name, side] of [['L', 1], ['R', -1]]) {
            part['leg' + name].rotation.x = -pose['leg' + name];
            part['knee' + name].rotation.x = pose['knee' + name];
            part['arm' + name].rotation.set(-pose['arm' + name], 0, side * pose['out' + name]);
            part['elbow' + name].rotation.set(-pose['elbow' + name], 0, name === 'R' ? pose.waveR : 0);
        }
        // The hips ride at the height that keeps the lower foot on the floor.
        const reach = side => THIGH * Math.cos(pose['leg' + side]) + SHIN * Math.cos(pose['leg' + side] - pose['knee' + side]);
        this.hips.position.y = Math.max(reach('L'), reach('R')) + SOLE;
        this.body.rotation.x = pose.lean;
        this.head.rotation.x = pose.nod - pose.lean;
        this.mouth.scale.y = .22 + pose.mouth * .9;
        const sits = this.data.keys.find(key => key.action === 'sit' && Math.hypot(key.x - now.x, key.z - now.z) < .8);
        this.stool.visible = !!sits && !seats.some(seat => Math.hypot(seat.x - sits.x, seat.z - sits.z) < .8);
        if (sits) this.stool.position.set(sits.x, 0, sits.z);
    }

    /** Where the camera looks when it follows this person. */
    spot(what) {
        this.root.updateMatrixWorld(true);
        return (what === 'face' ? this.head : this.body).localToWorld(new THREE.Vector3(0, what === 'face' ? .09 : .15, 0));
    }
}

const wood = paint('#9c7450'), cloth = paint('#6d7f73'), metal = paint('#55585c'), shade = paint('#f3dca6');
const FURNITURE = {
    table: () => [box(1.3, .06, .75, wood, 0, .72), ...[[-1, -1], [1, -1], [-1, 1], [1, 1]].map(([x, z]) => box(.06, .7, .06, wood, x * .58, .35, z * .31))],
    chair: () => [box(.46, .05, .46, wood, 0, .42), box(.46, .5, .05, wood, 0, .68, -.21),
        ...[[-1, -1], [1, -1], [-1, 1], [1, 1]].map(([x, z]) => box(.045, .4, .045, wood, x * .2, .2, z * .2))],
    sofa: () => [box(1.8, .42, .8, cloth, 0, .21), box(1.8, .45, .2, cloth, 0, .6, -.32), box(.2, .6, .8, cloth, -.9, .3), box(.2, .6, .8, cloth, .9, .3)],
    lamp: () => [solid(new THREE.CylinderGeometry(.14, .16, .03, 20), metal, 0, .015), solid(new THREE.CylinderGeometry(.015, .015, 1.4, 8), metal, 0, .7),
        solid(new THREE.CylinderGeometry(.13, .22, .28, 20), shade, 0, 1.5)],
    shelf: () => [box(.9, 1.8, .03, wood, 0, .9, -.15), ...[.03, .48, .93, 1.38, 1.79].map(y => box(.9, .03, .32, wood, 0, y)),
        box(.03, 1.8, .32, wood, -.45, .9), box(.03, 1.8, .32, wood, .45, .9), box(.3, .26, .2, cloth, -.2, .63), box(.22, .3, .2, metal, .2, 1.1)],
};

function boards() {
    const canvas = document.createElement('canvas');
    canvas.width = canvas.height = 256;
    const pen = canvas.getContext('2d');
    for (let i = 0; i < 4; i++) {
        pen.fillStyle = ['#b8936a', '#b08a62', '#bd9970', '#b48e66'][i];
        pen.fillRect(i * 64, 0, 64, 256);
        pen.fillStyle = '#8d6b48';
        pen.fillRect(i * 64, 0, 2, 256);
        pen.fillRect(i * 64, (i * 97) % 256, 64, 2);
    }
    const texture = new THREE.CanvasTexture(canvas);
    texture.wrapS = texture.wrapT = THREE.RepeatWrapping;
    texture.colorSpace = THREE.SRGBColorSpace;
    texture.anisotropy = 8;
    return texture;
}

function room({width, depth, height, wall}) {
    const group = new THREE.Group(), walls = paint(wall), trim = paint('#f4f1ea');
    // Each wall only shows from inside, so a camera standing outside looks straight through it.
    const side = (w, h, material, x, y, z, rx, ry) => {
        const mesh = new THREE.Mesh(new THREE.PlaneGeometry(w, h), material);
        mesh.position.set(x, y, z);
        mesh.rotation.set(rx, ry, 0);
        mesh.receiveShadow = true;
        group.add(mesh);
    };
    const floor = boards();
    floor.repeat.set(width / 1.2, depth / 1.2);
    side(width, depth, new THREE.MeshToonMaterial({map: floor, gradientMap: steps}), 0, 0, 0, -Math.PI / 2, 0);
    side(width, depth, new THREE.MeshBasicMaterial({color: '#e9e6de'}), 0, height, 0, Math.PI / 2, 0);
    side(width, height, walls, 0, height / 2, -depth / 2, 0, 0);
    side(width, height, walls, 0, height / 2, depth / 2, 0, Math.PI);
    side(depth, height, walls, -width / 2, height / 2, 0, 0, Math.PI / 2);
    side(depth, height, walls, width / 2, height / 2, 0, 0, -Math.PI / 2);
    group.add(box(width, .1, .02, trim, 0, .05, -depth / 2 + .01));
    for (const x of [-1, 1]) group.add(box(.02, .1, depth, trim, x * (width / 2 - .01), .05, 0));
    // A window in the back wall and a door in the left one, to show where things are as the camera moves.
    const back = -depth / 2 + .02, sky = new THREE.MeshBasicMaterial({color: '#cfe6f2'});
    group.add(box(1.3, 1.2, .03, trim, width * .2, 1.55, back), box(1.16, 1.06, .04, sky, width * .2, 1.55, back), box(.05, 1.06, .06, trim, width * .2, 1.55, back));
    group.add(box(.04, 2.08, .98, trim, -width / 2 + .02, 1.04, -depth * .2), box(.06, 2, .86, paint('#7d5a3c'), -width / 2 + .02, 1, -depth * .2),
        solid(new THREE.SphereGeometry(.035, 12, 10), metal, -width / 2 + .08, 1, -depth * .2 + .34));
    return group;
}

export class Stage {
    constructor(canvas) {
        this.renderer = new THREE.WebGLRenderer({canvas, antialias: true});
        this.renderer.shadowMap.enabled = true;
        this.camera = new THREE.PerspectiveCamera(50, 9 / 16, .05, 80);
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
            item.material?.map?.dispose();
            if (item.isLight) item.dispose();
        });
        this.data = data;
        this.scene = new THREE.Scene();
        this.scene.background = new THREE.Color('#20242a');
        this.scene.add(new THREE.HemisphereLight('#ffffff', '#b59f88', 1.7));
        const sun = new THREE.DirectionalLight('#fff3dc', 2.1), {width, depth, height} = data.room;
        // Inside the ceiling line, or the room would shade itself.
        sun.position.set(width * .3, height + 2, depth * .45);
        sun.castShadow = true;
        sun.shadow.mapSize.set(2048, 2048);
        sun.shadow.normalBias = .03;
        const reach = Math.max(width, depth);
        Object.assign(sun.shadow.camera, {left: -reach, right: reach, top: reach, bottom: -reach, near: .1, far: 30});
        this.scene.add(sun, room(data.room));
        for (const item of data.room.furniture) {
            const group = new THREE.Group();
            group.add(...FURNITURE[item.kind]());
            group.position.set(item.x, 0, item.z);
            group.rotation.y = item.turn * Math.PI / 180;
            this.scene.add(group);
        }
        this.people = data.people.map(person => new Person(person));
        for (const person of this.people) this.scene.add(person.root, person.stool);
    }

    draw(time) {
        const view = cameraAt(this.data.camera, time);
        const seats = this.data.room.furniture.filter(item => item.kind === 'chair' || item.kind === 'sofa');
        for (const person of this.people) person.draw(time, view, seats);
        const spot = what => what === 'room' ? new THREE.Vector3(0, 1.1, 0) : this.people[0].spot(what);
        this.camera.position.set(view.x, view.y, view.z);
        this.camera.lookAt(spot(view.look).lerp(spot(view.then), view.share));
        // Lenses as on a full-frame camera held upright.
        this.camera.fov = 2 * Math.atan(18 / view.lens) * 180 / Math.PI;
        this.camera.updateProjectionMatrix();
        this.renderer.render(this.scene, this.camera);
    }
}
