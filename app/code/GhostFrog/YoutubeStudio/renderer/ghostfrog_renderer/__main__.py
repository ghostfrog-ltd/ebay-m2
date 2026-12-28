"""run watch | check | sample | styles | transitions"""
import argparse
import os
import shutil
import tempfile
from pathlib import Path

from . import jobs, movement, pictures, sample, styles, transition_samples, voice
from .render import render
from .style import LOOKS

# renderer/ is app/code/GhostFrog/YoutubeStudio/renderer in the Magento project.
DEFAULT_ROOT = Path(__file__).resolve().parents[6] / "pub/media/ghostfrog_youtube"


def main() -> None:
    parser = argparse.ArgumentParser(prog="run", description="GhostFrog YouTube renderer")
    parser.add_argument("--root", type=Path, default=Path(os.environ.get("GHOSTFROG_YOUTUBE_MEDIA", DEFAULT_ROOT)),
                        help="the folder shared with Magento")
    commands = parser.add_subparsers(dest="command", required=True)
    commands.add_parser("watch", help="wait for work from Magento; leave it running")
    commands.add_parser("check", help="say what is installed and working")
    example = commands.add_parser("sample", help="make a short sample video, with every kind of shot in it")
    example.add_argument("output", type=Path)
    example.add_argument("--look", choices=sorted(LOOKS), default="explainer")
    example.add_argument("--long", action="store_true", help="wide instead of upright")
    commands.add_parser("styles", help="make the samples missing from Magento's Styles page")
    commands.add_parser("transitions", help="make the samples of the transitions again, after changing one")
    options = parser.parse_args()
    if options.command == "watch":
        if not options.root.parent.is_dir():
            parser.error(f"{options.root.parent} does not exist. Is this inside the Magento project?")
        jobs.watch(options.root)
    elif options.command == "check":
        check(options.root)
    elif options.command == "transitions":
        transition_samples.make()
    elif options.command == "styles":
        given_up = set()
        while styles.catch_up(options.root, given_up=given_up):
            pass
        if given_up:
            raise SystemExit(1)
    else:
        with tempfile.TemporaryDirectory() as folder:
            root = Path(folder)
            (root / "episodes/0/images").mkdir(parents=True)
            sample.picture(root / "episodes/0/images/sample.png", not options.long)
            result = render(sample.job(options.look, not options.long), root,
                            progress=lambda share, message: print(f"{share:4.0%} {message}", flush=True))
            shutil.copyfile(root / result["video"], options.output)
            print(result["summary"])


def check(root: Path) -> None:
    if root.is_dir():
        jobs.say_where(root)
    rows = [("ffmpeg", shutil.which("ffmpeg") is not None, "brew install ffmpeg"),
            ("Magento's folder", root.parent.is_dir(), f"expected {root.parent}"),
            ("Picture model", pictures.ready(), "run it once with: run pictures"),
            ("Movement", movement.ready(), movement.HELP)]
    if voice.available():
        try:
            audio, words = voice.narrator("bm_george", 1.0).speak("The voice works.")
            rows.append(("Voice", bool(len(audio) and len(words) == 3), "it made no sound"))
        except Exception as error:
            rows.append(("Voice", False, str(error)))
    else:
        rows.append(("Voice", False, "run it through ./run, which installs it"))
    for name, fine, fix in rows:
        print(f"{'OK     ' if fine else 'MISSING'} {name}" + ("" if fine else f": {fix}"))


if __name__ == "__main__":
    main()
