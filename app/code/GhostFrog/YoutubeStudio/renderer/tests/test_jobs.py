import json
import os
import subprocess
import sys
from pathlib import Path

import pytest

from ghostfrog_renderer import jobs, pictures, voice
from ghostfrog_renderer.render import inside, render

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
