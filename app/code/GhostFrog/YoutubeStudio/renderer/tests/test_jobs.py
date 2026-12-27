import json
import os
import signal
import subprocess
import sys
import threading
import time
from pathlib import Path

import pytest

from ghostfrog_renderer import jobs, pictures, splash, voice
from ghostfrog_renderer.render import inside, render, timeline, with_splash

BLANK = {"screen_text": "", "motion": "in", "focus": [.5, .5], "items": [], "unit": "", "layout": "row", "links": [],
         "image": None, "source": None}


@pytest.fixture
def root(tmp_path):
    (tmp_path / "jobs").mkdir()
    return tmp_path


def queue(root, number, spec):
    (root / f"jobs/{number}.json").write_text(json.dumps({"version": 1, "episode_id": 7, "folder": "episodes/7",
                                                          "format": "short", **spec}))


def status(root, number):
    return json.loads((root / f"jobs/{number}.status.json").read_text())


@pytest.fixture
def model(tmp_path_factory, monkeypatch):
    """Stands in for the picture model: a program that takes the same request and answers the same way."""
    place = tmp_path_factory.mktemp("model")
    for part in ("transformer", "text_encoder", "vae", "bin"):
        (place / part).mkdir()
    (place / "vae/diffusion_pytorch_model.safetensors").touch()
    for name in ("transformer/diffusion_pytorch_model", "text_encoder/model"):
        (place / f"{name}.safetensors.index.json").write_text(json.dumps({"weight_map": {"a": f"{name.split('/')[1]}-1.safetensors"}}))
        (place / f"{name}-1.safetensors").touch()
    (place / "draw.py").write_text(
        "import json, os, sys, time\n"
        "request = json.load(sys.stdin)\n"
        f"open({str(place / 'asked.json')!r}, 'w').write(json.dumps(request))\n"
        f"open({str(place / 'pid')!r}, 'w').write(str(os.getpid()))\n"
        "print('Loading, which must not count as a picture')\n"
        "for n, picture in enumerate(request['pictures']):\n"
        "    if picture['prompt'] == 'break': sys.exit('out of memory')\n"
        "    if picture['prompt'] == 'wait' and n: time.sleep(60)\n"
        "    open(picture['path'], 'wb').write(f'picture {n}'.encode())\n"
        "    print(json.dumps({'drawn': n}), flush=True)\n")
    monkeypatch.setattr(pictures, "PYTHON", Path(sys.executable))
    monkeypatch.setattr(pictures, "HERE", place)
    monkeypatch.setattr(pictures, "MODEL", place)
    return place


IMAGES = {"kind": "images", "count": 2, "steps": 0, "width": 768, "height": 1344,
          "shots": [{"id": "s01", "prompt": "A frog"}, {"id": "s04", "prompt": "A gate"}]}


def test_pictures_are_drawn_and_reported(root, model):
    queue(root, 3, IMAGES)
    assert jobs.run_one(root, log=lambda _: None)
    report = status(root, 3)
    assert report["state"] == "done"
    assert [image["shot"] for image in report["result"]["images"]] == ["s01", "s01", "s04", "s04"]
    assert [(root / image["path"]).read_text() for image in report["result"]["images"]] == [f"picture {n}" for n in range(4)]
    asked = json.loads((model / "asked.json").read_text())
    assert len({picture["seed"] for picture in asked["pictures"]}) == 4
    assert (asked["width"], asked["height"], asked["steps"]) == (768, 1344, pictures.STEPS)
    assert not list((root / "jobs").glob("*.running.json"))
    assert not jobs.run_one(root)


def test_without_the_model_it_says_what_to_do(root, model):
    # One part has not arrived yet.
    (model / "transformer/diffusion_pytorch_model-1.safetensors").unlink()
    assert not pictures.ready()
    queue(root, 4, IMAGES)
    jobs.run_one(root, log=lambda _: None)
    assert status(root, 4)["state"] == "failed"
    assert "run pictures" in status(root, 4)["message"]


def test_a_model_that_stops_says_why(root, model):
    queue(root, 4, {**IMAGES, "shots": [{"id": "s01", "prompt": "break"}]})
    jobs.run_one(root, log=lambda _: None)
    assert "out of memory" in status(root, 4)["message"]


def test_a_model_is_not_left_drawing_when_its_work_is_cancelled(model):
    drawing = pictures.draw([("wait", 1), ("wait", 2)], 8, 8)
    assert next(drawing) == b"picture 0"
    drawing.close()
    with pytest.raises(ProcessLookupError):
        os.kill(int((model / "pid").read_text()), 0)


def test_stopping_the_renderer_stops_the_drawing_and_keeps_the_job(root, model, monkeypatch):
    monkeypatch.setattr(jobs.styles, "catch_up", lambda *_: False)
    monkeypatch.setattr(jobs.tryouts, "catch_up", lambda *_: False)
    monkeypatch.setattr(jobs.shutil, "which", lambda _: "ffmpeg")
    before = signal.getsignal(signal.SIGTERM)
    queue(root, 8, {**IMAGES, "count": 1, "shots": [{"id": "s01", "prompt": "wait"}, {"id": "s02", "prompt": "wait"}]})

    def stop():
        while not list(root.glob("episodes/7/images/*.png")):
            time.sleep(.05)
        os.kill(os.getpid(), signal.SIGTERM)

    threading.Thread(target=stop, daemon=True).start()
    try:
        jobs.watch(root, log=lambda _: None)
    finally:
        signal.signal(signal.SIGTERM, before)
    with pytest.raises(ProcessLookupError):
        os.kill(int((model / "pid").read_text()), 0)
    assert (root / "jobs/8.json").exists()


def test_a_cancelled_job_stops(root, model):
    queue(root, 5, IMAGES)
    (root / "jobs/5.cancel").touch()
    jobs.run_one(root, log=lambda _: None)
    assert status(root, 5)["state"] == "cancelled"
    assert not (model / "asked.json").exists()
    assert not (root / "jobs/5.cancel").exists()


def test_a_job_cut_off_is_picked_up_again(root):
    (root / "jobs/6.running.json").write_text("{}")
    (root / "jobs/8.running.json").write_text("{}")
    (root / "jobs/8.cancel").touch()
    assert jobs.recover(root) == 1
    assert (root / "jobs/6.json").exists() and not (root / "jobs/8.json").exists()


@pytest.mark.parametrize("spec", [{"kind": "images", "folder": "../elsewhere"}, {"kind": "nonsense"},
                                  {"kind": "render", "version": 2}])
def test_odd_jobs_are_refused(root, spec):
    queue(root, 9, spec)
    jobs.run_one(root, log=lambda _: None)
    assert status(root, 9)["state"] == "failed"


def test_files_outside_the_folder_are_refused(root):
    (root.parent / "secret.txt").write_text("x")
    with pytest.raises(RuntimeError, match="outside"):
        inside(root, "../secret.txt")


def test_a_whole_video(root):
    """Two short shots with music, drawn, mixed and joined: the right size and length, with sound and captions."""
    (root / "music").mkdir()
    subprocess.run(["ffmpeg", "-v", "error", "-f", "lavfi", "-i", "sine=220:d=1", str(root / "music/tune.wav")], check=True)
    result = render({"folder": "episodes/7", "format": "short", "look": "sepia", "channel": "Test", "captions": True,
                     "music": "music/tune.wav", "music_volume": .2, "shots": [
                         {**BLANK, "id": "s01", "type": "title", "screen_text": "Hello", "narration": "Hello there."},
                         {**BLANK, "id": "s02", "type": "bars", "unit": "cm", "narration": "One and two.",
                          "items": [{"label": "One", "value": 1}, {"label": "Two", "value": 2}]}]},
                    root, narrator=voice.Silent())
    info = json.loads(subprocess.run(["ffprobe", "-v", "error", "-show_streams", "-of", "json", str(root / result["video"])],
                                     capture_output=True, check=True).stdout)["streams"]
    video, audio = (next(s for s in info if s["codec_type"] == kind) for kind in ("video", "audio"))
    assert (video["width"], video["height"], video["pix_fmt"]) == (1080, 1920, "yuv420p")
    assert abs(float(video["duration"]) - result["seconds"]) < .1
    assert abs(float(audio["duration"]) - float(video["duration"])) < .1
    assert "Hello there." in (root / result["captions"]).read_text()
    assert not (root / "episodes/7/render/parts").exists()


@pytest.mark.parametrize("start, note", [(0, 220), (6, 1760)])
def test_music_can_start_part_way_into_the_track(root, start, note):
    """A track that is a low note for six seconds and then a high one."""
    (root / "music").mkdir()
    subprocess.run(["ffmpeg", "-v", "error", "-f", "lavfi", "-i", "sine=220:d=6", "-f", "lavfi", "-i", "sine=1760:d=6",
                    "-filter_complex", "concat=n=2:v=0:a=1", str(root / "music/two.wav")], check=True)
    result = render({"folder": "episodes/7", "format": "short", "look": "sepia", "channel": "Test", "captions": False,
                     "music": "music/two.wav", "music_volume": .8, "music_start": start, "shots": [
                         {**BLANK, "id": "s01", "type": "title", "screen_text": "Hello", "narration": "Hello there."}]},
                    root, narrator=voice.Silent())
    sound = memoryview(subprocess.run(["ffmpeg", "-v", "error", "-i", str(root / result["video"]), "-ss", "0.2", "-t", "0.5",
                                       "-f", "s16le", "-ac", "1", "-"], capture_output=True, check=True).stdout).cast("h")
    # A note crosses zero twice in every wave.
    assert abs(sum((a < 0) != (b < 0) for a, b in zip(sound, sound[1:])) - note) < note * .1


LINE = {**BLANK, "type": "image", "seconds": 0, "voice": None}


class Speaks(voice.Silent):
    """Remembers what it was asked to say, and in whose voice."""

    def __init__(self):
        self.said = []

    def speak(self, text, voice=None):
        self.said.append((text, voice))
        return super().speak(text)


def test_a_line_is_spoken_in_one_go_while_the_picture_cuts():
    narrator = Speaks()
    shots = [{**LINE, "id": "s01", "narration": "I waited there all night,", "take": 0, "voice": "bm_lewis"},
             {**LINE, "id": "s02", "narration": "and nobody came.", "take": 0, "voice": "bm_lewis"},
             {**LINE, "id": "s03", "narration": "", "take": None, "seconds": 2.0},
             {**LINE, "id": "s04", "narration": "I came.", "take": 1, "voice": "bf_emma"}]
    placed, sound = timeline(shots, narrator, "short")
    assert narrator.said == [("I waited there all night, and nobody came.", "bm_lewis"), ("I came.", "bf_emma")]
    assert [item["shot"]["id"] for item in placed] == ["s01", "s02", "s03", "s04"]
    # No gaps or overlaps, and as much sound as picture.
    for one, two in zip(placed, placed[1:]):
        assert one["start"] + one["frames"] == two["start"]
    frames = placed[-1]["start"] + placed[-1]["frames"]
    assert abs(len(sound) / voice.RATE - frames / 30) < .01
    assert placed[2]["frames"] == 60
    # Each shot has its own words, timed from its own start, and the cut falls between two of them.
    assert [word for word, _, _ in placed[1]["words"]] == ["and", "nobody", "came."]
    assert placed[0]["words"][-1][2] <= placed[0]["frames"] / 30 and placed[1]["words"][0][1] >= -.02


def test_one_picture_can_run_over_two_peoples_lines():
    narrator = Speaks()
    placed, sound = timeline([{**LINE, "id": "s01", "narration": "Sign first.", "take": 0, "voice": "bf_emma"},
                              {**LINE, "id": "s02", "narration": "It is light.", "take": 1, "voice": "bm_lewis", "joined": True},
                              {**LINE, "id": "s03", "narration": "Why?", "take": 1, "voice": "bm_lewis"}], narrator, "short")
    assert narrator.said == [("Sign first.", "bf_emma"), ("It is light. Why?", "bm_lewis")]
    assert [item["shot"]["id"] for item in placed] == ["s01", "s03"]
    assert placed[1]["start"] == placed[0]["frames"]
    times = [time for _, start, end in placed[0]["words"] for time in (start, end)]
    assert len(placed[0]["words"]) == 5 and times == sorted(times)


def test_clips_fill_the_picture_and_last_as_long_as_the_shot(root):
    (root / "episodes/7/own").mkdir(parents=True)
    clip = root / "episodes/7/own/s01.mp4"
    subprocess.run(["ffmpeg", "-v", "error", "-f", "lavfi", "-i", "color=red:s=640x360:r=24:d=1", "-pix_fmt", "yuv420p", str(clip)], check=True)
    result = render({"folder": "episodes/7", "format": "short", "look": "realistic", "captions": False, "cuts": True, "end": False, "shots": [
        {**LINE, "id": "s01", "narration": "", "seconds": 3.0, "clips": [{"file": "episodes/7/own/s01.mp4", "seconds": 1}, {"file": "episodes/7/own/s01.mp4", "seconds": 2}]},
        {**LINE, "id": "s02", "narration": "", "seconds": 1.5, "image_prompt": "A gate"}]}, root, narrator=voice.Silent())
    assert result["seconds"] == 4.5
    # Still there at the end of its shot, long after the clip itself ran out.
    pixel = subprocess.run(["ffmpeg", "-v", "error", "-ss", "2.8", "-i", str(root / result["video"]), "-frames:v", "1", "-vf", "crop=2:2:540:960",
                            "-f", "rawvideo", "-pix_fmt", "rgb24", "-"], capture_output=True, check=True).stdout
    assert pixel[0] > 180 and pixel[1] < 60 and pixel[2] < 60


def test_the_end_fades_to_black_after_the_last_word(root):
    (root / "episodes/7/own").mkdir(parents=True)
    subprocess.run(["ffmpeg", "-v", "error", "-f", "lavfi", "-i", "color=white:s=360x640:r=24:d=5", "-pix_fmt", "yuv420p",
                    str(root / "episodes/7/own/s01.mp4")], check=True)
    result = render({"folder": "episodes/7", "format": "short", "look": "realistic", "captions": False, "cuts": True, "end": False, "black": 2, "shots": [
        {**LINE, "id": "s01", "narration": "", "seconds": 1.5, "clips": [{"file": "episodes/7/own/s01.mp4", "seconds": 1}]}]}, root, narrator=voice.Silent())
    assert result["seconds"] == 1.5 + 1 + 2
    grey = lambda at: subprocess.run(["ffmpeg", "-v", "error", "-ss", str(at), "-i", str(root / result["video"]), "-frames:v", "1", "-vf", "scale=1:1",
                                      "-f", "rawvideo", "-pix_fmt", "gray", "-"], capture_output=True, check=True).stdout[0]
    assert grey(1.4) > 200 and 60 < grey(2) < 180 and grey(2.55) < 5 and grey(4.4) < 5


def test_a_clip_that_is_not_one_says_so(root):
    (root / "bad.mp4").write_text("no")
    with pytest.raises(RuntimeError, match="could not be read"):
        render({"folder": "episodes/7", "format": "short", "look": "realistic", "end": False,
                "shots": [{**LINE, "id": "s01", "narration": "", "clips": [{"file": "bad.mp4", "seconds": 1}]}]}, root, narrator=voice.Silent())


def test_the_splash_screen_goes_first_or_after_the_first_line_but_never_inside_it():
    shots = [{**LINE, "id": "s01", "narration": "", "take": None}, {**LINE, "id": "s02", "narration": "One,", "take": 0},
             {**LINE, "id": "s03", "narration": "two.", "take": 0}, {**LINE, "id": "s04", "narration": "Three.", "take": 1, "joined": True},
             {**LINE, "id": "s05", "narration": "Four.", "take": 2}]
    order = lambda where: [shot["id"] for shot in with_splash(shots, {"where": where})]
    assert order("start") == ["splash", "s01", "s02", "s03", "s04", "s05"]
    assert order("hook") == ["s01", "s02", "s03", "s04", "splash", "s05"]
    assert order("none") == [shot["id"] for shot in with_splash(shots, None)] == ["s01", "s02", "s03", "s04", "s05"]


def test_a_video_with_the_splash_screen_and_its_sound(root):
    result = render({"folder": "episodes/7", "format": "short", "look": "realistic", "captions": True, "cuts": True, "end": False,
                     "splash": {"where": "start", "name": "GhostFrog", "small": ""}, "shots": [
                         {**LINE, "id": "s01", "narration": "", "seconds": 1.5, "image_prompt": "A gate"}]}, root, narrator=voice.Silent())
    assert result["seconds"] == splash.LENGTH + 1.5
    video = str(root / result["video"])
    grey = lambda at: subprocess.run(["ffmpeg", "-v", "error", "-ss", str(at), "-i", video, "-frames:v", "1", "-vf", "scale=1:1", "-f", "rawvideo",
                                      "-pix_fmt", "gray", "-"], capture_output=True, check=True).stdout[0]
    # Black with something on it, then the flash.
    assert grey(1.5) < 60 and grey(1.95) > 180
    loud = subprocess.run(["ffmpeg", "-i", video, "-t", "2.6", "-af", "volumedetect", "-f", "null", "-"], capture_output=True, text=True).stderr
    assert float(loud.split("max_volume: ")[1].split()[0]) > -12


def test_any_name_can_be_drawn():
    for name in ("GhostFrog", "Bob & Co", ""):
        shape, tall = splash.wordmark(name, 700)
        assert tall > 0 and (shape.getBounds().width() < 760)
