import json
import os
import subprocess
import sys

import pytest

from ghostfrog_renderer import jobs, movement


@pytest.fixture
def root(tmp_path):
    (tmp_path / "jobs").mkdir()
    (tmp_path / "episodes/7").mkdir(parents=True)
    subprocess.run(["ffmpeg", "-v", "error", "-f", "lavfi", "-i", "color=blue:s=768x1344", "-frames:v", "1", str(tmp_path / "episodes/7/a.png")], check=True)
    return tmp_path


@pytest.fixture
def ltx(tmp_path_factory, monkeypatch):
    """Stands in for LTX: takes the same words and writes them down."""
    home = tmp_path_factory.mktemp("ltx")
    program, model = home / "ltx-2-mlx/.venv/bin/ltx-2-mlx", home / "models/ltx-2.5-mlx-q8/transformer-distilled.safetensors"
    for path in (program, model):
        path.parent.mkdir(parents=True)
        path.touch()
    program.write_text(f"#!{sys.executable}\nimport json, sys\nwords = sys.argv[1:]\nopen({str(home / 'asked')!r}, 'a').write(json.dumps(words) + '\\n')\n"
                       "if 'break' in words: sys.exit('out of memory')\nopen(words[words.index('-o') + 1], 'wb').write(b'clip')\n")
    program.chmod(0o755)
    monkeypatch.setattr(movement, "HOME", home)
    return home


def queue(root, shots):
    (root / "jobs/5.json").write_text(json.dumps({"version": 1, "kind": "animate", "episode_id": 7, "folder": "episodes/7", "format": "short", "shots": shots}))


def status(root):
    return json.loads((root / "jobs/5.status.json").read_text())


def shot(name, prompt="He blinks", seconds=3):
    return {"id": name, "image": "episodes/7/a.png", "prompt": prompt, "seconds": seconds}


def test_clips_are_a_length_the_model_can_make():
    for seconds in (.1, 1, 2.4, 3, 4.9, 30):
        count = movement.frames(seconds)
        assert (count - 1) % 8 == 0 and 25 <= count <= movement.LONGEST
        assert count / movement.FPS >= min(seconds, 5) - .001 or count == movement.LONGEST


def test_pictures_become_clips(root, ltx):
    queue(root, [shot("s01"), shot("s02", seconds=2)])
    jobs.run_one(root, log=lambda _: None)
    report = status(root)
    assert report["state"] == "done", report
    assert [clip["path"] for clip in report["result"]["clips"]] == ["episodes/7/clips/s01-5.mp4", "episodes/7/clips/s02-5.mp4"]
    assert (root / "episodes/7/clips/s02-5.mp4").read_bytes() == b"clip"
    asked = [json.loads(line) for line in (ltx / "asked").read_text().splitlines()]
    assert asked[0][asked[0].index("--prompt") + 1] == "He blinks" and "704" in asked[0]
    assert movement.pace(root) is not None


def test_what_was_finished_is_kept_when_one_fails_and_not_made_again(root, ltx):
    queue(root, [shot("s01"), shot("s02", "break")])
    jobs.run_one(root, log=lambda _: None)
    assert status(root)["state"] == "failed" and "out of memory" in status(root)["message"]
    assert [clip["shot"] for clip in status(root)["result"]["clips"]] == ["s01"]
    queue(root, [shot("s01"), shot("s02")])
    jobs.run_one(root, log=lambda _: None)
    assert status(root)["state"] == "done" and len((ltx / "asked").read_text().splitlines()) == 3


def test_without_ltx_it_says_so(root, monkeypatch, tmp_path):
    monkeypatch.setattr(movement, "HOME", tmp_path / "nowhere")
    queue(root, [shot("s01")])
    jobs.run_one(root, log=lambda _: None)
    assert status(root)["state"] == "failed" and "LTX is not installed" in status(root)["message"]
