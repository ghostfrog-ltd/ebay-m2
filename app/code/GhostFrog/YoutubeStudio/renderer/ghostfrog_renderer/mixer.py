"""
The sound of a video whose picture is already made. Its page in Magento plays the same recording with the same sums, in
view/adminhtml/web/js/mixer.js, so what is heard there is what comes out here. Change one and the other must change too.
"""
import json
import re
import subprocess
from pathlib import Path

import numpy as np

from . import ending
from .files import write
from .voice import RATE

OUT = 48000
SHEET, PICTURE, VOICES, ECHO = "sheet.json", "picture.mp4", "voices.flac", "echo.wav"
LEVEL = -22.0      # dB, how loud everybody is before anything is turned up or down.
PEAK = -1.5        # dB, and no louder than this at any moment.
LOUDNESS = -14.0   # What YouTube plays at.
DOWN, UP, NEAR = .25, .6, 1.0  # Seconds the music takes to drop and to come back, and a pause too short for it to.


def level(sound: np.ndarray) -> float:
    """How loud speech is to the ear, in dB: without its pauses, and with the high sounds counting for more."""
    said = sound[np.abs(sound) > .01]
    if said.size < RATE // 20:
        return LEVEL
    power = np.abs(np.fft.rfft(sound)) ** 2
    pitch = np.fft.rfftfreq(sound.size, 1 / RATE)
    heard = power * (1 + .585 * pitch ** 2 / (pitch ** 2 + 1500 ** 2)) ** 2
    return float(10 * np.log10((said ** 2).mean() * heard.sum() / power.sum()))


def even(narration: np.ndarray, lines: list) -> None:
    """Makes everybody as loud as each other. Somebody who whispers one line and shouts the next still does."""
    for who in {line["who"] for line in lines}:
        theirs = [narration[_at(line["start"]):_at(line["end"])] for line in lines if line["who"] == who]
        sound = np.concatenate(theirs)
        if not sound.size or not np.abs(sound).max():
            continue
        gain = min(10 ** ((LEVEL - level(sound)) / 20), .98 / float(np.abs(sound).max()))
        for part in theirs:
            part *= gain


def _at(seconds: float) -> int:
    return round(seconds * RATE)


def echo() -> np.ndarray:
    """What one clap sounds like in a big stone room: two answers from the far wall, dying away."""
    length = int(1.7 * RATE)
    time = np.arange(length) / RATE
    noise = np.random.default_rng(1796).normal(size=length) * np.exp(-time / .32) * np.clip((time - .02) / .03, 0, 1)
    # Softer, as stone gives back less of the high sounds.
    noise = np.convolve(noise, np.hanning(9) / np.hanning(9).sum(), "same")
    noise *= .6 / np.sqrt((noise ** 2).sum())
    for after, much in ((.19, .5), (.38, .25)):
        noise[int(after * RATE)] += much
    return (noise * .9).astype(np.float32)


def duck(lines: list, drop: float) -> list:
    """How loud the music is over time, as (second, share) points with straight lines between them."""
    spans = []
    for start, end in sorted((line["start"], line["end"]) for line in lines):
        if spans and start - spans[-1][1] < NEAR:
            spans[-1][1] = max(spans[-1][1], end)
        else:
            spans.append([start, end])
    return [point for start, end in spans for point in ((start - DOWN, 1.0), (start, drop), (end, drop), (end + UP, 1.0))]


def save(folder: Path, narration: np.ndarray, sheet: dict) -> None:
    """What the page needs to play it: everybody's lines on one recording, and where each one is."""
    save_sound(folder / VOICES, narration)
    save_echo(folder / ECHO)
    # Lines tried in other voices are part of it now, or not wanted.
    for old in (folder / "said").glob("*"):
        old.unlink()
    write(folder / SHEET, sheet)


def save_echo(path: Path) -> None:
    save_sound(path, echo())


def save_sound(path: Path, sound: np.ndarray) -> None:
    part = path.with_name("part-" + path.name)
    _wav(part, sound)
    part.replace(path)


def _wav(path: Path, sound: np.ndarray) -> None:
    _ffmpeg(["-f", "f32le", "-ar", str(RATE), "-ac", "1", "-i", "-", str(path)], np.clip(sound, -1, 1).astype("<f4").tobytes())


def _ffmpeg(arguments: list, sound: bytes | None = None) -> subprocess.CompletedProcess:
    result = subprocess.run(["ffmpeg", "-y", "-hide_banner", *arguments], input=sound, capture_output=True)
    if result.returncode != 0:
        raise RuntimeError("The sound could not be mixed: " + result.stderr.decode(errors="replace")[-400:])
    return result


def _read(path: Path, rate: int, channels: int, before: list = (), after: list = ()) -> np.ndarray:
    data = _ffmpeg([*before, "-i", str(path), *after, "-vn", "-f", "f32le", "-ar", str(rate), "-ac", str(channels), "-"]).stdout
    return np.frombuffer(data, "<f4").reshape(-1, channels).copy()


def share(value, least: float, most: float, usual: float) -> float:
    return min(most, max(least, float(usual if value is None else value)))


def voices(recording: np.ndarray, sheet: dict, people: dict, lines: dict) -> np.ndarray:
    """Everybody at their own volume, with their own echo."""
    out, room = np.zeros_like(recording), echo()
    for line in sheet["lines"]:
        person = people.get(line["who"]) or {}
        start, end = _at(line["start"]), _at(line["end"])
        said = recording[start:end] * share(person.get("volume"), 0, 2, 1) * share(lines.get(line["id"]), 0, 2, 1)
        out[start:start + said.size] += said
        much = share(person.get("echo"), 0, 1, 0)
        if much and said.size:
            size = said.size + room.size - 1
            wet = np.fft.irfft(np.fft.rfft(said, size) * np.fft.rfft(room, size), size)[:max(0, out.size - start)] * much
            out[start:start + wet.size] += wet.astype(np.float32)
    return out


def mix(job: dict, root: Path, inside, progress=lambda share, message: None) -> dict:
    """Puts the voices and the music together as they were set, and lays them under the picture."""
    folder = root / job["folder"] / "render"
    if not all((folder / name).is_file() for name in (SHEET, PICTURE, VOICES)):
        raise RuntimeError("The pictures and voices are not made yet. Make the video first.")
    sheet = json.loads((folder / SHEET).read_text(encoding="utf-8"))
    length, fade = float(sheet["length"]), float(sheet["fade"])
    words, black = job.get("ending"), length - fade
    if words:
        # Its words stay on the black for as long as they need, with the music going down under them.
        fade = share(words.get("seconds"), 2, 30, 5)
        length = black + fade
    progress(.1, "Mixing the voices")
    said = voices(_read(folder / VOICES, RATE, 1)[:, 0], sheet, job.get("people") or {}, job.get("lines") or {})
    parts = folder / "mix"
    parts.mkdir(exist_ok=True)
    try:
        (parts / "voices.f32").write_bytes(said.astype("<f4").tobytes())
        sound = ["-f", "f32le", "-ar", str(RATE), "-ac", "1", "-i", str(parts / "voices.f32")]
        both = "[0:a]aresample=48000,pan=stereo|c0=c0|c1=c0[say]"
        if job.get("music"):
            progress(.3, "Mixing the music")
            start = share(job.get("music_start"), 0, 3600, 0)
            tune = _read(inside(root, job["music"]), OUT, 2, ["-stream_loop", "-1"],
                         ["-af", f"atrim=start={start:.2f},asetpts=PTS-STARTPTS", "-t", f"{length:.3f}"])
            time = np.arange(len(tune)) / OUT
            points = duck(sheet["lines"], 1 - share(job.get("duck"), 0, 1, .75)) or [(0.0, 1.0)]
            tune *= (share(job.get("music_volume"), 0, 1, .5) * np.interp(time, *zip(*points))
                     * np.clip((length - time) / fade, 0, 1)).astype(np.float32)[:, None]
            (parts / "music.f32").write_bytes(tune.astype("<f4").tobytes())
            sound += ["-f", "f32le", "-ar", str(OUT), "-ac", "2", "-i", str(parts / "music.f32")]
            both += ";[say][1:a]amix=inputs=2:duration=longest:normalize=0[both]"
        else:
            both += f";[say]apad=whole_dur={length:.3f}[both]"
        progress(.6, "Setting how loud it is")
        # One turn of the volume for all of it. Evening it out as it goes would undo what was set.
        said_so = _ffmpeg([*sound, "-filter_complex", both + ";[both]ebur128[out]", "-map", "[out]", "-f", "null", "-"]).stderr.decode()
        found = re.findall(r"I:\s+(-?[\d.]+) LUFS", said_so)
        now = float(found[-1]) if found else -70.0
        gain = 0.0 if now < -60 else LOUDNESS - now
        _ffmpeg([*sound, "-filter_complex", f"{both};[both]volume={gain:.2f}dB,alimiter=limit={10 ** (PEAK / 20):.4f}:level=false[out]",
                 "-map", "[out]", "-c:a", "aac", "-b:a", "192k", "-ar", str(OUT), str(parts / "sound.m4a")])
        progress(.8, "Joining it to the picture")
        unfinished, seen = folder / "video.part.mp4", folder / PICTURE
        if words:
            ending.make(words["text"], fade, job["format"], parts / "words.mp4")
            seen = ending.join(seen, black, parts / "words.mp4", parts)
        _ffmpeg(["-i", str(seen), "-i", str(parts / "sound.m4a"), "-map", "0:v", "-map", "1:a", "-c", "copy",
                 "-t", f"{length:.3f}", "-movflags", "+faststart", str(unfinished)])
        # Only a finished file takes the real name.
        unfinished.replace(folder / "video.mp4")
        # So that Magento can tell when it has been changed since.
        write(folder / SHEET, sheet | {"ended": words or None})
    finally:
        for part in parts.glob("*"):
            part.unlink()
        parts.rmdir()
    return {"video": f"{job['folder']}/render/video.mp4", "seconds": round(length, 1), "summary": f"{length:.0f} seconds, mixed"}
