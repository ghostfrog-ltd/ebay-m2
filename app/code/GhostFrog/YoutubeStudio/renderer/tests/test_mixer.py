import json
import subprocess

import numpy as np
import pytest

from ghostfrog_renderer import mixer, tryouts, voice
from ghostfrog_renderer.render import inside, render

RATE = voice.RATE


def tone(pitch, seconds, loud=.2):
    return (loud * np.sin(2 * np.pi * pitch * np.arange(round(seconds * RATE)) / RATE)).astype(np.float32)


def pitch_of(sound):
    return float(np.argmax(np.abs(np.fft.rfft(sound))) * RATE / len(sound))


class Hums(voice.Silent):
    """Everybody is a note, some far quieter than others."""
    name = "hums"
    LOUD = {"bm_george": .05, "bf_emma": .5}

    def speak(self, text, voice=None, speed=1.0):
        return tone(220, 1.2 / speed, self.LOUD[voice]), [(word, i * .1, i * .1 + .1) for i, word in enumerate(text.split())]


SHOT = {"type": "title", "screen_text": "Hello", "image_prompt": "", "motion": "still", "focus": [.5, .5], "items": [], "unit": "", "layout": "row",
        "links": [], "image": None, "source": None, "character": False, "people": [], "setting": "plain"}
SHOTS = [{**SHOT, "id": "s01", "narration": "Hello there.", "who": "Monster", "voice": "bm_george", "take": 0},
         {**SHOT, "id": "s02", "narration": "", "seconds": 2.5},
         {**SHOT, "id": "s03", "narration": "Go away.", "who": "Sarah", "voice": "bf_emma", "take": 1}]


@pytest.fixture
def made(tmp_path):
    root = tmp_path / "media"
    (root / "music").mkdir(parents=True)
    subprocess.run(["ffmpeg", "-v", "error", "-f", "lavfi", "-i", "sine=1000:d=3", str(root / "music/a tune.wav")], check=True)
    job = {"folder": "episodes/7", "format": "short", "look": "realistic", "captions": False, "cuts": True, "end": False, "black": 2, "mixer": True,
           "said_by": {"Monster": {"voice": "bm_george"}}, "shots": SHOTS}
    result = render(job, root, narrator=Hums())
    return root, result, json.loads((root / "episodes/7/render/sheet.json").read_text())


def heard(path, rate=RATE):
    data = subprocess.run(["ffmpeg", "-v", "error", "-i", str(path), "-f", "f32le", "-ac", "1", "-ar", str(rate), "-"], capture_output=True, check=True).stdout
    return np.frombuffer(data, "<f4")


def loud(sound, start, end):
    return 10 * np.log10((sound[round(start * RATE):round(end * RATE)] ** 2).mean() + 1e-12)


def note(sound, pitch, start, end):
    part = sound[round(start * RATE):round(end * RATE)]
    return 20 * np.log10(2 * abs(np.mean(part * np.exp(-2j * np.pi * pitch * np.arange(len(part)) / RATE))) + 1e-9)


def test_the_picture_and_the_voices_are_made_apart(made):
    root, result, sheet = made
    assert result["picture"] == "episodes/7/render/picture.mp4" and "video" not in result
    streams = subprocess.run(["ffprobe", "-v", "error", "-show_entries", "stream=codec_type", "-of", "csv=p=0", str(root / result["picture"])],
                             capture_output=True, text=True).stdout.split()
    assert streams == ["video"]
    assert [(line["id"], line["who"], line["text"]) for line in sheet["lines"]] == [("s01", "Monster", "Hello there."), ("s03", "Sarah", "Go away.")]
    assert sheet["people"] == {"Monster": {"voice": "bm_george"}} and sheet["fade"] == 2
    sound = heard(root / "episodes/7/render/voices.flac")
    assert abs(len(sound) / RATE - sheet["length"]) < .01
    # Ten times apart when they were spoken.
    levels = [loud(sound, line["start"], line["end"]) for line in sheet["lines"]]
    assert abs(levels[0] - levels[1]) < 1 and abs(levels[0] - mixer.LEVEL) < 1
    assert not (root / "episodes/7/render/parts").exists()


def test_everything_set_is_heard(made):
    root, _, sheet = made
    job = {"folder": "episodes/7", "music": "music/a tune.wav", "music_volume": .5, "music_start": 1, "duck": .75,
           "people": {"Monster": {"volume": .5, "echo": 0}}, "lines": {"s03": 2}}
    result = mixer.mix(job, root, inside)
    sound = heard(root / result["video"])
    assert abs(len(sound) / RATE - sheet["length"]) < .1
    first, second = sheet["lines"]
    quiet = (first["end"] + second["start"]) / 2
    # Half against double is four times, which is 12 dB.
    assert 11 < note(sound, 220, second["start"] + .2, second["end"] - .2) - note(sound, 220, first["start"] + .2, first["end"] - .2) < 13.2
    assert abs(note(sound, 1000, quiet - .2, quiet + .2) - note(sound, 1000, first["start"] + .3, first["end"] - .3) - 12) < 1.5
    assert loud(sound, sheet["length"] - .1, sheet["length"]) < -45
    assert not (root / "episodes/7/render/mix").exists()
    said = subprocess.run(["ffmpeg", "-hide_banner", "-i", str(root / result["video"]), "-af", "ebur128", "-f", "null", "-"], capture_output=True, text=True).stderr
    assert abs(float(said.rsplit("I:", 1)[1].split()[0]) - mixer.LOUDNESS) < 2


def test_an_echo_carries_on_after_the_words(made):
    root, _, sheet = made
    after = sheet["lines"][0]["end"]
    levels = []
    for much in (0, .8):
        mixer.mix({"folder": "episodes/7", "people": {"Monster": {"echo": much}}}, root, inside)
        levels.append(loud(heard(root / "episodes/7/render/video.mp4"), after + .1, after + .4))
    assert levels[0] < -60 and levels[1] > -45


def test_nothing_is_mixed_before_there_is_a_picture(tmp_path):
    with pytest.raises(RuntimeError, match="not made yet"):
        mixer.mix({"folder": "episodes/7"}, tmp_path, inside)


def test_the_music_drops_once_for_lines_close_together():
    lines = [{"start": 1, "end": 2}, {"start": 2.5, "end": 3}, {"start": 6, "end": 7}]
    assert mixer.duck(lines, .25) == [(.75, 1), (1, .25), (3, .25), (3.6, 1), (5.75, 1), (6, .25), (7, .25), (7.6, 1)]


@pytest.mark.parametrize("depth", [.76, 1, 1.12])
def test_a_deeper_voice_takes_as_long_to_say_it(depth):
    sound, words = voice.say(Hums(), "One two.", "bm_george", 1, depth)
    assert abs(len(sound) / RATE - 1.2) < .01
    assert abs(pitch_of(sound) - 220 * depth) < 2
    assert words[1][1] == pytest.approx(.1 / depth)


def test_samples_wait_for_real_work(tmp_path, monkeypatch):
    monkeypatch.setattr(tryouts.voice, "available", lambda: True)
    monkeypatch.setattr(tryouts.voice, "narrator", lambda *_: Hums())
    monkeypatch.setattr(tryouts, "VOICES", ("bm_george",))
    monkeypatch.setattr(tryouts, "DEPTHS", (100, 76))
    (tmp_path / "jobs").mkdir()
    job = tmp_path / "jobs/5.json"
    job.write_text("{}")
    assert tryouts.catch_up(tmp_path, lambda _: None) and [path.name for path in tmp_path.glob("voices/*")] == ["echo.wav"]
    job.unlink()
    assert tryouts.catch_up(tmp_path, lambda _: None)
    assert sorted(path.name for path in tmp_path.glob("voices/*")) == ["bm_george-100.mp3", "bm_george-76.mp3", "echo.wav"]
    assert not tryouts.catch_up(tmp_path, lambda _: None)
