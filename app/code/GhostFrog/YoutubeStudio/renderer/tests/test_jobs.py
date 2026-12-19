import base64
import json
import subprocess
import threading
from http.server import BaseHTTPRequestHandler, HTTPServer

import cv2
import numpy as np
import pytest

from ghostfrog_renderer import drawthings, jobs, voice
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
def draw_things(monkeypatch):
    """Stands in for the app: answers like its API with a small picture."""
    asked = []
    png = cv2.imencode(".png", np.full((32, 32, 3), 120, np.uint8))[1].tobytes()

    class Handler(BaseHTTPRequestHandler):
        def reply(self, data):
            self.send_response(200)
            self.end_headers()
            self.wfile.write(json.dumps(data).encode())

        def do_GET(self):
            self.reply({})

        def do_POST(self):
            asked.append(json.loads(self.rfile.read(int(self.headers["Content-Length"]))))
            self.reply({"images": [base64.b64encode(png).decode()]})

        def log_message(self, *_):
            pass

    server = HTTPServer(("127.0.0.1", 0), Handler)
    threading.Thread(target=server.serve_forever, daemon=True).start()
    monkeypatch.setattr(drawthings, "URL", f"http://127.0.0.1:{server.server_port}")
    yield asked
    server.shutdown()


IMAGES = {"kind": "images", "count": 2, "steps": 0, "negative": "text", "width": 768, "height": 1344,
          "shots": [{"id": "s01", "prompt": "A frog"}, {"id": "s04", "prompt": "A gate"}]}


def test_pictures_are_drawn_and_reported(root, draw_things):
    queue(root, 3, IMAGES)
    assert jobs.run_one(root, log=lambda _: None)
    report = status(root, 3)
    assert report["state"] == "done"
    assert [image["shot"] for image in report["result"]["images"]] == ["s01", "s01", "s04", "s04"]
    assert all((root / image["path"]).stat().st_size > 50 for image in report["result"]["images"])
    assert len({request["seed"] for request in draw_things}) == 4
    assert "steps" not in draw_things[0]
    assert not list((root / "jobs").glob("*.running.json"))
    assert not jobs.run_one(root)


def test_without_draw_things_it_says_what_to_do(root, monkeypatch):
    monkeypatch.setattr(drawthings, "URL", "http://127.0.0.1:9")
    queue(root, 4, IMAGES)
    jobs.run_one(root, log=lambda _: None)
    assert status(root, 4)["state"] == "failed"
    assert "Open it, choose a model" in status(root, 4)["message"]


def test_a_cancelled_job_stops(root, draw_things):
    queue(root, 5, IMAGES)
    (root / "jobs/5.cancel").touch()
    jobs.run_one(root, log=lambda _: None)
    assert status(root, 5)["state"] == "cancelled"
    assert draw_things == []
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
