import json
import os
import time

import numpy as np
import pytest

from ghostfrog_renderer import asks, mixer, voice
from test_mixer import Hums, heard, pitch_of

RATE = voice.RATE


@pytest.fixture
def root(tmp_path, monkeypatch):
    (tmp_path / "asks").mkdir()
    monkeypatch.setattr(asks, "_narrator", lambda _: Hums())
    return tmp_path


def ask(root, name="0123456789ab", **more):
    path = root / f"asks/{name}.json"
    path.write_text(json.dumps({"folder": "episodes/7", "name": name, "voice": "bm_george", "speed": 1, "depth": .84,
                                "lines": [{"id": "s01", "text": "Hello there."}, {"id": "s03", "text": "Go away."}], **more}))
    return path


def test_somebodys_lines_in_another_voice(root):
    path = ask(root)
    assert asks.answer(root, lambda _: None) and not path.exists()
    lines = json.loads((root / "episodes/7/render/said/0123456789ab.json").read_text())["lines"]
    sound = heard(root / "episodes/7/render/said/0123456789ab.flac")
    assert list(lines) == ["s01", "s03"]
    start, end = (round(second * RATE) for second in lines["s03"])
    assert abs(pitch_of(sound[start:end]) - 220 * .84) < 2
    assert abs(mixer.level(sound[start:end]) - mixer.LEVEL) < 1
    assert not asks.answer(root, lambda _: None)


def test_what_goes_wrong_is_said_and_old_ones_are_left(root):
    ask(root, voice="nobody")
    assert asks.answer(root, lambda _: None)
    assert "error" in json.loads((root / "episodes/7/render/said/0123456789ab.json").read_text())
    old = ask(root, "aaaaaaaaaaaa")
    os.utime(old, (time.time() - 5000,) * 2)
    ask(root, "bbbbbbbbbbbb", folder="../elsewhere")
    (root / "asks/broken.json").write_text("{")
    assert not asks.answer(root, lambda _: None) and not list((root / "asks").glob("*"))
