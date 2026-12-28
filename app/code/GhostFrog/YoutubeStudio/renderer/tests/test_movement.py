import json
import subprocess
import sys

import pytest

from ghostfrog_renderer import jobs, movement, render


@pytest.fixture
def root(tmp_path):
    (tmp_path / "jobs").mkdir()
    (tmp_path / "episodes/7").mkdir(parents=True)
    subprocess.run(["ffmpeg", "-v", "error", "-f", "lavfi", "-i", "color=blue:s=768x1344", "-frames:v", "1", str(tmp_path / "episodes/7/a.png")], check=True)
    return tmp_path


@pytest.fixture
def models(tmp_path_factory, monkeypatch):
    """Stands in for LTX and FLUX: takes the same words and writes them down."""
    home = tmp_path_factory.mktemp("models")
    ltx, flux, model = home / "ltx-2-mlx/.venv/bin/python", home / ".venv/bin/mflux-generate-flux3-edit", home / "models/ltx-2.5-mlx-q8/transformer-distilled.safetensors"
    for path in (ltx, flux, model):
        path.parent.mkdir(parents=True)
        path.touch()
    ltx.write_text(f"#!{sys.executable}\nimport json, sys\nask = json.load(sys.stdin)\nopen({str(home / 'asked')!r}, 'a').write(json.dumps(ask) + '\\n')\n"
                   "if ask['prompt'] == 'break': sys.exit('out of memory')\nif ask['rough']: open(ask['stage'], 'wb').write(b'stage')\nopen(ask['output'], 'wb').write(b'clip')\n")
    flux.write_text(f"#!{sys.executable}\nimport sys\nwords = sys.argv[1:]\nsaid = open(words[words.index('--prompt-file') + 1], 'rb').read()\n"
                    "open(words[words.index('--output') + 1], 'wb').write(open(words[words.index('--image-paths') + 1], 'rb').read() if said == b'A real picture' else said)\n")
    for path in (ltx, flux):
        path.chmod(0o755)
    monkeypatch.setattr(movement, "HOME", home)
    return home


def work(root, kind, clips):
    (root / "jobs/5.json").write_text(json.dumps({"version": 1, "kind": kind, "episode_id": 7, "folder": "episodes/7", "format": "short", "clips": clips}))
    jobs.run_one(root, log=lambda _: None)
    return json.loads((root / "jobs/5.status.json").read_text())


def clip(name, prompt="He runs", seconds=3, **more):
    return {"id": name, "image": "episodes/7/a.png", "prompt": prompt, "seconds": seconds, **more}


def asked(models):
    return [json.loads(line) for line in (models / "asked").read_text().splitlines()]


def test_clips_are_a_length_the_model_can_make():
    for seconds in (.1, 1, 2.4, 3, 4.9, 30):
        count = movement.frames(seconds)
        assert (count - 1) % 8 == 0 and 25 <= count <= movement.LONGEST
        assert count / movement.FPS >= min(seconds, 5) - .001 or count == movement.LONGEST


def test_starting_pictures_are_drawn(root, models):
    report = work(root, "starts", [clip("s01b", "At the door")])
    assert report["state"] == "done", report
    path = report["result"]["clips"][0]["path"]
    assert path.endswith("-start.png") and (root / path).read_text() == "At the door"
    assert movement.pace(root, "starts") is not None and movement.pace(root, "rough") is None


def test_a_rough_clip_is_finished_and_not_made_again(root, models):
    report = work(root, "rough", [clip("s01a"), clip("s01b", seconds=2)])
    assert report["state"] == "done", report
    rough = report["result"]["clips"][1]["path"]
    seed = int(rough.removesuffix(".mp4").rsplit("-", 1)[1])
    report = work(root, "full", [clip("s01b", seconds=2, seed=seed, rough=rough)])
    assert report["state"] == "done", report
    before, after = asked(models)[1:]
    assert before["rough"] and not after["rough"] and after["seed"] == before["seed"] and after["frames"] == before["frames"]
    assert after["stage"] == str((root / rough).with_suffix(".safetensors").resolve())
    assert report["result"]["clips"][0]["path"].endswith("-full.mp4")


def test_what_was_finished_is_kept_when_one_fails_and_not_made_again(root, models):
    report = work(root, "rough", [clip("s01a"), clip("s01b", "break")])
    assert report["state"] == "failed" and "out of memory" in report["message"]
    assert [made["shot"] for made in report["result"]["clips"]] == ["s01a"]
    assert work(root, "rough", [clip("s01a"), clip("s01b")])["state"] == "done" and len(asked(models)) == 3


def test_in_one_go_each_clip_does_every_stage_it_has_left(root, models):
    every = ["starts", "rough", "full"]
    report = work(root, "whole", [clip("s01a", stages=every[1:]), clip("s01b", stages=every, start_prompt="A real picture")])
    assert report["state"] == "done", report
    made = report["result"]["clips"]
    assert [(one["shot"], one["stage"]) for one in made] == [("s01a", "rough"), ("s01a", "full"), ("s01b", "starts"), ("s01b", "rough"), ("s01b", "full")]
    assert made[2]["prompt"] == "A real picture" and made[3]["prompt"] == "He runs"
    rough, full = asked(models)[2:]
    assert rough["seed"] == full["seed"] and full["stage"] == str((root / made[3]["path"]).with_suffix(".safetensors").resolve())


def test_in_one_go_a_clip_that_fails_does_not_stop_the_others(root, models):
    report = work(root, "whole", [clip("s01a", "break", stages=["rough", "full"]), clip("s01b", stages=["rough", "full"])])
    assert report["state"] == "failed" and "1 of 2" in report["message"] and "out of memory" in report["message"]
    assert [one["shot"] for one in report["result"]["clips"]] == ["s01b", "s01b"]


def test_without_the_models_it_says_so(root, monkeypatch, tmp_path):
    monkeypatch.setattr(movement, "HOME", tmp_path / "nowhere")
    report = work(root, "rough", [clip("s01a")])
    assert report["state"] == "failed" and "not installed" in report["message"]


def test_clips_share_the_time_of_their_scene():
    assert render.shares([5, 5, 5], 100) == [33, 34, 33] and sum(render.shares([1, 2.5, 4], 337)) == 337
