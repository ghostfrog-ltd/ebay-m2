"""Makes the video: speak, time the shots, draw them side by side on several cores, then join and mix."""
import multiprocessing
import os
import subprocess
import wave
from concurrent.futures import ProcessPoolExecutor, as_completed
from pathlib import Path

import cv2
import numpy as np
import skia

from . import captions, draw, mixer, shots, splash, transitions, voice
from .style import FPS, LOOKS, frame

# Seconds of breath before a shot's words, after them, and longer after a diagram or chart to take it in. Shorts go
# quicker, as people swipe away from a pause.
PACE = {"long": (.12, .28, .5), "short": (.06, .14, .2)}
FADE = 1.0                     # Seconds the last picture takes to go black, for a video that ends on black.
SHORTEST = 1.4                 # No shot flashes by quicker than this.
BLACK = bytes((0, 0, 0, 255))
LOUDNESS = "loudnorm=I=-14:TP=-1.5:LRA=11"  # What YouTube plays at.


def with_splash(shot_list: list, wanted: dict | None) -> list:
    """Puts the splash screen first, or after the first thing said, as films do once they have your attention."""
    if not wanted or wanted.get("where") not in ("start", "hook"):
        return shot_list
    at = 0
    if wanted["where"] == "hook":
        first = next((n for n, shot in enumerate(shot_list) if shot["narration"].strip()), 0)
        take = shot_list[first].get("take")
        at = first + 1
        # Never in the middle of somebody's line, or of a picture that carries on.
        while at < len(shot_list) and (shot_list[at].get("joined") or take is not None and shot_list[at].get("take") == take):
            at += 1
    screen = {"id": "splash", "type": "splash", "narration": "", "seconds": splash.LENGTH, "name": wanted.get("name") or "GhostFrog",
              "small": wanted.get("small") or ""}
    return [*shot_list[:at], screen, *shot_list[at:]]


def takes(shot_list: list) -> list:
    """Groups shots next to each other that share one line of speech, so its voice is not broken up by the cuts."""
    groups = []
    for shot in shot_list:
        take = shot.get("take")
        if groups and take is not None and shot["narration"].strip() and groups[-1][-1].get("take") == take:
            groups[-1].append(shot)
        else:
            groups.append([shot])
    return groups


def timeline(shot_list: list, narrator, format_: str, progress=lambda share, message: None, lines: list | None = None) -> tuple:
    """Speaks every shot. Returns the shots with their frames and words, and the whole narration. `lines` is given who said what, and when."""
    lead, after, read = PACE[format_]
    placed, sound, start, done = [], [], 0, 0
    for group in takes(shot_list):
        progress(done / len(shot_list), f"Recording shot {done + 1} of {len(shot_list)}")
        done += len(group)
        text = " ".join(shot["narration"].strip() for shot in group).strip()
        audio, words = voice.say(narrator, text, group[0].get("voice"), float(group[0].get("speed") or 1), float(group[0].get("depth") or 1)) \
            if text else (np.zeros(0, np.float32), [])
        tail = after + (read if group[-1]["type"] in ("diagram", "bars", "gears", "source") else 0)
        length = max(group[0].get("seconds") or SHORTEST, len(audio) / voice.RATE + (lead + tail if words else 0))
        frames = max(len(group), round(length * FPS))
        samples = np.zeros(round(frames / FPS * voice.RATE), np.float32)
        at = round(lead * voice.RATE)
        samples[at:at + len(audio)] = audio[: max(0, len(samples) - at)]
        if text and lines is not None:
            begins = start / FPS + at / voice.RATE
            lines.append({"id": group[0]["id"], "who": group[0].get("who") or "", "text": text, "start": begins,
                          "end": begins + min(len(audio), len(samples) - at) / voice.RATE})
        sound.append(samples)
        # The picture changes in the gap before the next shot's first word.
        cut, first = 0, 0
        for n, shot in enumerate(group):
            count = len(shot["narration"].split())
            said, first = words[first:first + count], first + count
            if n == len(group) - 1:
                end = frames
            else:
                end = round((lead + (words[first - 1][2] + words[first][1]) / 2) * FPS)
                end = min(max(end, cut + 1), frames - (len(group) - 1 - n))
            placed.append({"shot": shot, "start": start + cut, "frames": end - cut,
                           "words": [(word, s + lead - cut / FPS, e + lead - cut / FPS) for word, s, e in said]})
            cut = end
        start += frames
    return joined(placed), np.concatenate(sound) if sound else np.zeros(0, np.float32)


def joined(placed: list) -> list:
    """One picture over several people's lines is one shot, or its movement would start again with each line."""
    result = []
    for item in placed:
        if item["shot"].get("joined") and result:
            last = result[-1]
            later = last["frames"] / FPS
            last["words"] = last["words"] + [(word, s + later, e + later) for word, s, e in item["words"]]
            last["frames"] += item["frames"]
        else:
            result.append(item)
    return result


def _encoder(path: Path, width: int, height: int) -> subprocess.Popen:
    return subprocess.Popen(
        ["ffmpeg", "-y", "-v", "error", "-f", "rawvideo", "-pix_fmt", "rgba", "-s", f"{width}x{height}", "-r", str(FPS),
         "-i", "-", "-an", "-c:v", "libx264", "-preset", "veryfast", "-crf", "19", "-maxrate", "14M", "-bufsize", "28M",
         "-pix_fmt", "yuv420p",
         "-colorspace", "bt709", "-color_primaries", "bt709", "-color_trc", "bt709",
         "-vf", "scale=out_color_matrix=bt709:out_range=tv", "-g", str(FPS * 2), "-threads", "2", str(path)],
        stdin=subprocess.PIPE, stderr=subprocess.PIPE)


class Clip:
    """A video's frames, filling the picture. One that is too short is slowed a little, then holds its last frame."""
    SLOWEST = 1.6

    def __init__(self, path: str, width: int, height: int, frames: int):
        found = subprocess.run(["ffprobe", "-v", "error", "-select_streams", "v:0", "-show_entries", "stream=duration:format=duration",
                                "-of", "default=nw=1:nk=1", path], capture_output=True, text=True).stdout.split()
        lasts = next((float(value) for value in found if value.replace(".", "", 1).isdigit() and float(value) > 0), 0)
        if not lasts:
            raise RuntimeError(f"The clip could not be read: {Path(path).name}")
        slow = min(self.SLOWEST, max(1.0, frames / FPS / lasts))
        self.size, self.last = (height, width, 4), None
        self.reader = subprocess.Popen(
            ["ffmpeg", "-v", "error", "-i", path, "-an", "-vf", f"setpts={slow:.4f}*(PTS-STARTPTS),fps={FPS},"
             f"scale={width}:{height}:force_original_aspect_ratio=increase:flags=lanczos,crop={width}:{height}",
             "-frames:v", str(frames), "-f", "rawvideo", "-pix_fmt", "rgba", "-threads", "2", "-"],
            stdout=subprocess.PIPE, stderr=subprocess.DEVNULL)

    def frame(self) -> np.ndarray:
        data = self.reader.stdout.read(int(np.prod(self.size)))
        if len(data) == np.prod(self.size):
            self.last = np.frombuffer(data, np.uint8).reshape(self.size)
        if self.last is None:
            raise RuntimeError("A clip has no pictures in it.")
        return self.last.copy()

    def close(self) -> None:
        self.reader.stdout.close()
        self.reader.terminate()
        self.reader.wait()


class Clips:
    """Clips one after another, cut hard, sharing a shot's time by how long each was meant to be."""

    def __init__(self, clips: list, width: int, height: int, frames: int):
        self.size, self.now, self.left = (width, height), None, 0
        self.queue = [(clip["path"], count) for clip, count in zip(clips, shares([clip["seconds"] for clip in clips], frames)) if count]

    def frame(self) -> np.ndarray:
        if self.left == 0 and self.queue:
            self.close()
            path, self.left = self.queue.pop(0)
            self.now = Clip(path, *self.size, self.left)
        self.left -= 1
        return self.now.frame()

    def close(self) -> None:
        if self.now:
            self.now.close()
            self.now = None


def shares(weights: list, frames: int) -> list:
    """Splits a number of frames by weight, with none lost to rounding."""
    total, ends, passed = sum(weights), [], 0.0
    for weight in weights:
        passed += weight
        ends.append(round(frames * passed / total))
    return [end - start for start, end in zip([0, *ends], ends)]


class Source:
    """A shot's own picture, frame after frame, without captions. It begins `early` frames before the shot does and goes on `late` frames
    after it, for the transitions on either side, so that nothing stands still in them."""

    def __init__(self, task: dict, size, page: np.ndarray, finish):
        self.task, self.size, self.page, self.finish = task, size, page, finish
        self.early, seen = task.get("early", 0), task["frames"] - task["black"]
        self.index, self.last = -self.early, seen - 1
        self.clip = Clips(task["clips"], size.width, size.height, self.early + seen + task.get("late", 0)) if task["clips"] else None
        picture = draw.load_picture(task["picture"]) if task["picture"] else None
        self.scene = shots.Scene(size, LOOKS[task["look"]], task["shot"], task["words"], task["frames"] / FPS, task["channel"], picture)

    def skip(self, frames: int) -> None:
        self.index += frames
        for _ in range(frames if self.clip else 0):
            self.clip.frame()

    def frame(self) -> np.ndarray:
        index, self.index = self.index, self.index + 1
        inside_ = min(max(index, 0), self.last)
        if self.task["shot"]["type"] == "splash":
            return splash.picture(self.size, self.task["shot"]["name"], self.task["shot"]["small"], inside_)
        image = self.clip.frame() if self.clip else shots.render(self.scene, self.page.copy(), inside_)
        return np.ascontiguousarray(self.finish.apply(image, inside_))

    def close(self) -> None:
        if self.clip:
            self.clip.close()


def draw_shot(task: dict) -> tuple:
    """Draws one shot to its own file. Runs in its own process."""
    cv2.setNumThreads(1)
    look, size = LOOKS[task["look"]], frame(task["format"], task["captions"])
    page = draw.paper(look, size.width, size.height)
    finish = draw.Finish(look, size.width, size.height)
    early, late = task.get("early", 0), task.get("late", 0)
    fade, seen = round(FADE * FPS), task["frames"] - task["black"]
    own, other = Source(task, size, page, finish), None
    encoder = _encoder(Path(task["path"]), size.width, size.height)
    try:
        own.skip(early)
        for index in range(task["frames"]):
            if index >= seen:
                encoder.stdin.write(BLACK * (size.width * size.height))
                continue
            image = own.frame()
            if index < early:
                if index == 0:
                    before = task["before"]
                    other = Source(before, size, page, finish)
                    other.skip(before.get("early", 0) + before["frames"])
                image = transitions.frame(task["shot"]["transition"], other.frame(), image, early + index, early)
            elif late and index >= seen - late:
                if index == seen - late:
                    if other:
                        other.close()
                    other = Source(task["after"], size, page, finish)
                image = transitions.frame(task["after"]["shot"]["transition"], image, other.frame(), index - seen + late, late)
            # Over the transition, so that the words stay readable in it.
            if task["captions"] and task["words"]:
                captions.overlay(skia.Surface(image).getCanvas(), size, task["words"], index / FPS, task["caption_style"])
            if task["black"] and index >= seen - fade:
                image[..., :3] = image[..., :3] * ((seen - 1 - index) / fade)
            encoder.stdin.write(image.tobytes())
    except BrokenPipeError:
        pass
    finally:
        encoder.stdin.close()
        own.close()
        if other:
            other.close()
    message = encoder.stderr.read().decode(errors="replace")
    if encoder.wait() != 0:
        raise RuntimeError(f"ffmpeg failed on shot {task['shot']['id']}: {message[-400:]}")
    return task["number"], task["frames"]


def still(task: dict, index: int) -> np.ndarray:
    """One finished frame, for checking a shot without making a video."""
    look, size = LOOKS[task["look"]], frame(task["format"], task["captions"])
    picture = draw.load_picture(task["picture"]) if task["picture"] else None
    scene = shots.Scene(size, look, task["shot"], task["words"], task["frames"] / FPS, task["channel"], picture)
    image = shots.render(scene, draw.paper(look, size.width, size.height), index)
    image = np.ascontiguousarray(draw.Finish(look, size.width, size.height).apply(image, index))
    if task["captions"] and task["words"]:
        captions.overlay(skia.Surface(image).getCanvas(), size, task["words"], index / FPS, task["caption_style"])
    return image


def tasks(job: dict, placed: list, root: Path, folder: Path) -> list:
    result = []
    for n, item in enumerate(placed):
        picture, clips = item["shot"].get("image"), item["shot"].get("clips") or []
        result.append({"number": n, "look": job.get("look", "explainer"), "format": job["format"],
                       "captions": bool(job.get("captions")), "caption_style": job.get("caption_style", "yellow"),
                       "channel": job.get("channel", ""), "shot": {**item["shot"], "cuts": bool(job.get("cuts"))},
                       "words": item["words"], "frames": item["frames"], "black": item.get("black", 0),
                       "picture": str(inside(root, picture)) if picture else None,
                       "clips": [{"path": str(inside(root, clip["file"])), "seconds": max(.1, float(clip["seconds"]))} for clip in clips],
                       "path": str(folder / f"shot-{n:03d}.mp4")})
    for last, now in zip(result, result[1:]):
        now["early"] = last["late"] = transitions.half(now["shot"].get("transition"), last["frames"] - last["black"], now["frames"] - now["black"], FPS)
    # Each draws its own half of a transition, so it needs to know what is on the other side.
    for last, now, plain in [(last, now, dict(last)) for last, now in zip(result, result[1:]) if now["early"]]:
        now["before"], last["after"] = plain, {key: value for key, value in now.items() if key != "before"}
    return result


def inside(root: Path, name: str) -> Path:
    """A file under the shared folder; a job can never name one outside it."""
    path = (root / name).resolve()
    if not path.is_relative_to(root.resolve()):
        raise RuntimeError(f"That file is outside the episode folder: {name}")
    if not path.is_file():
        raise RuntimeError(f"A file is missing: {name}")
    return path


def render(job: dict, root: Path, narrator=None, progress=lambda share, message: None, check=lambda: None) -> dict:
    """The whole video. `check` raises to stop early."""
    if job.get("look", "explainer") not in LOOKS:
        raise RuntimeError(f"Unknown look: {job['look']}")
    output = root / job["folder"] / "render"
    parts = output / "parts"
    parts.mkdir(parents=True, exist_ok=True)
    for old in parts.glob("*"):
        old.unlink()
    narrator = narrator or voice.narrator(job.get("voice", "bm_george"), float(job.get("speed", 1)))
    size = frame(job["format"], bool(job.get("captions")))

    def speaking(share, message):
        check()
        progress(share * .15, message)

    ending = [shots.end_shot(size)] if job.get("end", True) else []
    lines = []
    placed, narration = timeline([*with_splash(job["shots"], job.get("splash")), *ending], narrator, job["format"], speaking, lines)
    black = round(float(job.get("black") or 0) * FPS)
    if black and placed:
        # After the last word, so that none of it is lost.
        extra = round(FADE * FPS) + black
        placed[-1] |= {"frames": placed[-1]["frames"] + extra, "black": black}
        narration = np.concatenate([narration, np.zeros(round(extra / FPS * voice.RATE), np.float32)])
    if job.get("mixer"):
        mixer.even(narration, lines)
    for item in placed:
        if item["shot"]["type"] == "splash":
            # With the speech, so that music makes way for it too.
            boom, at = splash.sound(voice.RATE), round(item["start"] / FPS * voice.RATE)
            narration[at:at + len(boom)] += boom[:len(narration) - at]
            lines.append({"id": "splash", "who": "", "text": "", "start": item["start"] / FPS, "end": item["start"] / FPS + len(boom[:len(narration) - at]) / voice.RATE})
    work = tasks(job, placed, root, parts)
    total = sum(item["frames"] for item in work)
    done = 0
    # Leaves cores free for everything else the Mac is doing.
    workers = max(1, min(6, (os.cpu_count() or 4) // 2, len(work)))
    with ProcessPoolExecutor(workers, mp_context=multiprocessing.get_context("spawn")) as pool:
        # Longest first, so one long shot is not left to finish alone.
        running = [pool.submit(draw_shot, task) for task in sorted(work, key=lambda task: -task["frames"])]
        try:
            for finished in as_completed(running):
                done += finished.result()[1]
                check()
                progress(.15 + .75 * done / total, f"Drawing, {done // FPS} of {total // FPS} seconds done")
        except BaseException:
            for future in running:
                future.cancel()
            raise

    progress(.92, "Joining and mixing")
    video = output / "video.mp4"
    words = [(text, item["start"] / FPS + s, item["start"] / FPS + e) for item in placed for text, s, e in item["words"]]
    (output / "video.srt").write_text(captions.srt(words), encoding="utf-8")
    if job.get("mixer"):
        # The sound is put to it on its own page.
        _picture(work, parts, output / mixer.PICTURE)
        mixer.save(output, narration, {"length": total / FPS, "fade": max(1.5, float(job.get("black") or 0)),
                                       "lines": sorted(lines, key=lambda line: line["start"]), "people": job.get("said_by") or {},
                                       "transitions": job.get("transitions") or {}})
        video = output / mixer.PICTURE
    else:
        _join(work, narration, total / FPS, job, root, parts, video)
    for part in parts.glob("*"):
        part.unlink()
    parts.rmdir()
    return {"picture" if job.get("mixer") else "video": f"{job['folder']}/render/{video.name}", "captions": f"{job['folder']}/render/video.srt",
            "seconds": round(total / FPS, 1),
            "summary": f"{total / FPS:.0f} seconds, {len(job['shots'])} shots, "
                       + ("no voice installed" if narrator.name == "silent" else f"voice {narrator.name}")}


def _picture(work: list, parts: Path, picture: Path) -> None:
    (parts / "list.txt").write_text("".join(f"file '{Path(task['path']).name}'\n" for task in work))
    unfinished = picture.with_suffix(".part.mp4")
    result = subprocess.run(["ffmpeg", "-y", "-v", "error", "-f", "concat", "-i", str(parts / "list.txt"), "-c", "copy",
                             "-movflags", "+faststart", str(unfinished)], capture_output=True)
    if result.returncode != 0:
        raise RuntimeError("ffmpeg could not join the video: " + result.stderr.decode(errors="replace")[-400:])
    unfinished.replace(picture)


def _join(work: list, narration: np.ndarray, length: float, job: dict, root: Path, parts: Path, video: Path) -> None:
    (parts / "list.txt").write_text("".join(f"file '{Path(task['path']).name}'\n" for task in work))
    speech = parts / "speech.wav"
    with wave.open(str(speech), "wb") as file:
        file.setnchannels(1)
        file.setsampwidth(2)
        file.setframerate(voice.RATE)
        file.writeframes((np.clip(narration, -1, 1) * 32767).astype("<i2").tobytes())
    command = ["ffmpeg", "-y", "-v", "error", "-f", "concat", "-i", str(parts / "list.txt"), "-i", str(speech)]
    silent = not narration.size or float(np.abs(narration).max()) < 1e-4
    music = job.get("music")
    out = max(1.5, float(job.get("black") or 0))
    if music:
        command += ["-stream_loop", "-1", "-i", str(inside(root, music))]
        # The music drops while the narrator speaks and fades at the end.
        mix = (f"[1:a]aresample=48000,aformat=channel_layouts=stereo,asplit[say][key];"
               f"[2:a]atrim=start={max(0.0, float(job.get('music_start') or 0)):.2f},asetpts=PTS-STARTPTS,"
               f"aresample=48000,aformat=channel_layouts=stereo,volume={float(job.get('music_volume', .12)):.3f}[tune];"
               f"[tune][key]sidechaincompress=threshold=0.02:ratio=6:attack=40:release=500[low];"
               f"[say][low]amix=inputs=2:duration=first:normalize=0,"
               f"afade=t=out:st={max(0, length - out):.2f}:d={out:.2f},{LOUDNESS}[out]")
    else:
        # Evening out the loudness of pure silence only adds hiss.
        mix = "[1:a]aresample=48000,aformat=channel_layouts=stereo" + ("" if silent else "," + LOUDNESS) + "[out]"
    unfinished = video.with_suffix(".part.mp4")
    command += ["-filter_complex", mix, "-map", "0:v", "-map", "[out]", "-c:v", "copy", "-c:a", "aac", "-b:a", "192k",
                "-ar", "48000", "-t", f"{length:.3f}", "-movflags", "+faststart", str(unfinished)]
    result = subprocess.run(command, capture_output=True)
    if result.returncode != 0:
        raise RuntimeError("ffmpeg could not join the video: " + result.stderr.decode(errors="replace")[-400:])
    # Only a finished file takes the real name.
    unfinished.replace(video)
