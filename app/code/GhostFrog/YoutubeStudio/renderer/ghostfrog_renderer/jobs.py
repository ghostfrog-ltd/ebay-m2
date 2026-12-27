"""Watches the folder shared with Magento for work, does one job at a time and reports back in a status file."""
import fcntl
import json
import re
import shlex
import shutil
import signal
import threading
import time
import traceback
from pathlib import Path

from . import asks, mixer, movement, pictures, styles, tryouts, voice
from .files import write
from .render import inside, render

VERSION = 1


class Cancelled(Exception):
    pass


class Job:
    def __init__(self, root: Path, number: int, spec: dict):
        self.root, self.number, self.spec = root, number, spec
        self.jobs = root / "jobs"
        self.last = 0.0
        self.made = None    # What is finished so far, for work so long that each piece should be handed over at once.

    def check(self) -> None:
        if (self.jobs / f"{self.number}.cancel").exists():
            raise Cancelled()

    def progress(self, share: float, message: str) -> None:
        self.check()
        # Often enough to look alive, not so often that it slows the work.
        if time.time() - self.last > .5:
            self.last = time.time()
            self.report("running", share, message, self.made)

    def report(self, state: str, share: float, message: str, result: dict | None = None) -> None:
        write(self.jobs / f"{self.number}.status.json", {"state": state, "progress": round(share, 3), "message": message,
                                                         "result": result, "updated_at": int(time.time())})

    def run(self) -> None:
        spec = self.spec
        self.report("running", 0, "Starting")
        if spec.get("version") != VERSION:
            raise RuntimeError("This job is for another version of the renderer.")
        if not re.fullmatch(r"episodes/\d+", spec.get("folder", "")) or spec.get("format") not in ("short", "long"):
            raise RuntimeError("This job is not one the renderer understands.")
        if spec["kind"] == "images":
            result = self.images()
        elif spec["kind"] in movement.STAGES:
            result = self.clips()
        elif spec["kind"] == "render":
            result = render(spec, self.root, progress=self.progress, check=self.check)
        elif spec["kind"] == "mix":
            result = mixer.mix(spec, self.root, inside, progress=self.progress)
        else:
            raise RuntimeError(f"Unknown kind of job: {spec['kind']}")
        self.check()
        self.report("done", 1, "Done", result)

    def clips(self) -> dict:
        """One stage of the clips: the pictures they start from, rough clips, or those same clips at full size."""
        spec, stage = self.spec, self.spec["kind"]
        if not all(re.fullmatch(r"s\d{2,3}[a-z]", clip["id"]) for clip in spec["clips"]):
            raise RuntimeError("A clip has an odd name.")
        self.made = {"clips": []}
        total, done = movement.work(stage, spec["clips"]) or 1, 0.0
        for n, clip in enumerate(spec["clips"]):
            seed = int(clip.get("seed") or (self.number * 7919 + n))
            # The seed is in the name, as finishing a rough clip needs the same one.
            name = f"{spec['folder']}/clips/{clip['id']}-{self.number}-{seed}" + {"starts": "-start.png", "rough": ".mp4", "full": "-full.mp4"}[stage]
            # Picked up again after a stop, it does not make the finished ones twice.
            if not (self.root / name).is_file():
                pace = movement.pace(self.root, stage)
                wait = "" if pace is None else f", about {max(1, round(pace * (total - done) / 60))} minutes left"
                message = {"starts": "Drawing starting picture", "rough": "Making rough clip", "full": "Making full size clip"}[stage] \
                    + f" {n + 1} of {len(spec['clips'])}{wait}"

                def check() -> None:
                    self.progress(done / total, message)

                self.last = 0
                picture, output = inside(self.root, clip["image"]), self.root / name
                if stage == movement.STARTS:
                    movement.start(picture, clip["prompt"], spec["format"], seed, output, self.root, check)
                else:
                    movement.animate(picture, clip["prompt"], clip["seconds"], spec["format"], seed, output, self.root, check, stage == movement.ROUGH,
                                     inside(self.root, clip["rough"]) if clip.get("rough") else None)
            done += movement.work(stage, [clip])
            self.made["clips"].append({"shot": clip["id"], "path": name, "prompt": clip["prompt"]})
        return self.made

    def images(self) -> dict:
        spec = self.spec
        if not pictures.ready():
            raise RuntimeError(pictures.HELP)
        folder = self.root / spec["folder"] / "images"
        folder.mkdir(parents=True, exist_ok=True)
        wanted = [(shot, n) for shot in spec["shots"] for n in range(int(spec["count"]))]
        if not all(re.fullmatch(r"s\d{2,3}", shot["id"]) for shot, _ in wanted):
            raise RuntimeError("A shot has an odd name.")
        seeds = [(self.number * 7919 + i * 104729) % 2 ** 31 for i in range(len(wanted))]
        drawn = pictures.draw([(shot["prompt"], seed) for (shot, _), seed in zip(wanted, seeds)], int(spec["width"]),
                              int(spec["height"]), int(spec.get("steps", 0)))
        made = []
        try:
            for i, (shot, n) in enumerate(wanted):
                self.last = 0
                self.progress(i / len(wanted), "Getting the picture model ready" if i == 0
                              else f"Drawing picture {i + 1} of {len(wanted)}")
                data = styles.finish(next(drawn), spec.get("look", ""))
                name = f"{shot['id']}-{self.number}-{n + 1}.png"
                (folder / name).write_bytes(data)
                made.append({"shot": shot["id"], "path": f"{spec['folder']}/images/{name}", "prompt": shot["prompt"]})
        finally:
            drawn.close()
        return {"images": made}


def claim(root: Path) -> Job | None:
    """Takes the oldest waiting job by renaming it, so it cannot be taken twice."""
    waiting = sorted((int(path.stem), path) for path in (root / "jobs").glob("*.json") if path.stem.isdigit())
    for number, path in waiting:
        taken = path.with_name(f"{number}.running.json")
        try:
            path.rename(taken)
            return Job(root, number, json.loads(taken.read_text(encoding="utf-8")))
        except FileNotFoundError:
            continue  # Cancelled in the meantime.
        except ValueError:
            Job(root, number, {}).report("failed", 0, "The job file could not be read.")
            taken.unlink(missing_ok=True)
    return None


def recover(root: Path) -> int:
    """Puts back jobs that were cut off when the renderer last stopped."""
    found = 0
    for taken in (root / "jobs").glob("*.running.json"):
        number = taken.name.split(".")[0]
        if (root / "jobs" / f"{number}.cancel").exists():
            taken.unlink()
        else:
            taken.rename(taken.with_name(f"{number}.json"))
            found += 1
    return found


def run_one(root: Path, log=print) -> bool:
    job = claim(root)
    if job is None:
        return False
    log(f"Job {job.number}: {job.spec.get('kind')} for episode {job.spec.get('episode_id')}")
    try:
        job.run()
        log(f"Job {job.number}: done")
    except Cancelled:
        job.report("cancelled", 0, "Cancelled", job.made)
        log(f"Job {job.number}: cancelled")
    except KeyboardInterrupt:
        # Put it back for next time.
        (job.jobs / f"{job.number}.running.json").rename(job.jobs / f"{job.number}.json")
        raise
    except Exception as error:
        traceback.print_exc()
        job.report("failed", 0, str(error) or type(error).__name__, job.made)
    (job.jobs / f"{job.number}.running.json").unlink(missing_ok=True)
    (job.jobs / f"{job.number}.cancel").unlink(missing_ok=True)
    return True


def _heartbeat(root: Path, stop: threading.Event) -> None:
    """Tells Magento the renderer is there, also in the middle of a long job."""
    has_voice = voice.available()
    while True:
        write(root / "renderer.json", {"seen_at": int(time.time()), "images": pictures.ready(), "voice": has_voice,
                                         "movement": movement.ready(), "mixer": True, "asks": True})
        if stop.wait(15):
            return


def say_where(root: Path) -> None:
    """Leaves the command that starts the renderer, for Magento to show when it is off."""
    (root / "start.txt").write_text(shlex.quote(str(Path(__file__).resolve().parents[1] / "run")) + " watch\n", encoding="utf-8")


def _stop(*_) -> None:
    raise KeyboardInterrupt


def watch(root: Path, log=print) -> None:
    # Stopped from outside, it tidies up as it does for Ctrl-C, or the picture model would go on drawing by itself.
    signal.signal(signal.SIGTERM, _stop)
    (root / "jobs").mkdir(parents=True, exist_ok=True)
    if shutil.which("ffmpeg") is None:
        raise SystemExit("ffmpeg is missing. Install it with: brew install ffmpeg")
    lock = open(root / "renderer.lock", "w")
    try:
        fcntl.flock(lock, fcntl.LOCK_EX | fcntl.LOCK_NB)
    except BlockingIOError:
        raise SystemExit("The renderer is already running.")
    say_where(root)
    again = recover(root)
    stop = threading.Event()
    threading.Thread(target=_heartbeat, args=(root, stop), daemon=True).start()
    log(f"Watching {root}. Leave this open; Ctrl-C stops it." + (f" Picking up {again} unfinished job(s)." if again else ""))
    given_up, looked = set(), 0.0
    try:
        while True:
            # These take seconds, and somebody is waiting to hear them.
            if asks.answer(root, log) or run_one(root, log):
                continue
            # With nothing else to do, makes any sample the Styles page is still missing.
            if time.time() - looked > 15:
                if tryouts.catch_up(root, log, given_up) or styles.catch_up(root, log, given_up):
                    continue
                looked = time.time()
            time.sleep(.5)
    except KeyboardInterrupt:
        log("Stopped.")
    finally:
        stop.set()
        (root / "renderer.json").unlink(missing_ok=True)
