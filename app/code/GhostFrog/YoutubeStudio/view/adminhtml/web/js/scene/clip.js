/** Turns a scene into an MP4 in the browser, one exact frame at a time. */
import {ArrayBufferTarget, Muxer} from '../lib/mp4-muxer.js';
import {Stage} from './stage.js';

export const WIDTH = 1080, HEIGHT = 1920, FPS = 30; // The same as the renderer's own videos.

export async function makeClip(scene, progress = () => {}) {
    const settings = {codec: 'avc1.640032', width: WIDTH, height: HEIGHT, framerate: FPS, bitrate: 12e6};
    if (!window.VideoEncoder || !(await VideoEncoder.isConfigSupported(settings)).supported) {
        throw new Error('This browser cannot make videos. Use an up-to-date Chrome or Safari.');
    }
    const canvas = document.createElement('canvas'), stage = new Stage(canvas), frames = Math.round(scene.seconds * FPS);
    const muxer = new Muxer({target: new ArrayBufferTarget(), fastStart: 'in-memory', video: {codec: 'avc', width: WIDTH, height: HEIGHT, frameRate: FPS}});
    let broken = null;
    const encoder = new VideoEncoder({output: (chunk, about) => muxer.addVideoChunk(chunk, about), error: error => { broken = error; }});
    try {
        encoder.configure(settings);
        stage.size(WIDTH, HEIGHT);
        stage.load(scene);
        for (let n = 0; n < frames; n++) {
            stage.draw(n / FPS);
            const frame = new VideoFrame(canvas, {timestamp: Math.round(n * 1e6 / FPS), duration: Math.round(1e6 / FPS)});
            encoder.encode(frame, {keyFrame: n % (FPS * 2) === 0});
            frame.close();
            progress((n + 1) / frames);
            do await new Promise(done => setTimeout(done)); while (encoder.encodeQueueSize > 4 && !broken);
            if (broken) throw broken;
        }
        await encoder.flush();
        muxer.finalize();
        return new Blob([muxer.target.buffer], {type: 'video/mp4'});
    } finally {
        if (encoder.state !== 'closed') encoder.close();
        stage.renderer.dispose();
        stage.renderer.forceContextLoss();
    }
}
