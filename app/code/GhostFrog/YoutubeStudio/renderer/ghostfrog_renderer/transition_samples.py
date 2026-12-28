"""The little moving samples of the transitions on the Scenes tab. Made once, with `run transitions`, and kept with the module's code."""
import subprocess
from pathlib import Path

import numpy as np
import skia

from . import transitions
from .style import FPS

FOLDER = Path(__file__).resolve().parents[2] / "view/adminhtml/web/images/transitions"
WIDTH, HEIGHT, HOLD = 216, 384, .8


def _paint(colour: int, **more) -> skia.Paint:
    return skia.Paint(Color=colour, AntiAlias=True, **more)


def _sky(canvas, top: int, bottom: int) -> None:
    canvas.drawPaint(skia.Paint(Shader=skia.GradientShader.MakeLinear([(0, 0), (0, HEIGHT)], [top, bottom])))


def night() -> np.ndarray:
    """A street at night, with some windows lit."""
    image = np.zeros((HEIGHT, WIDTH, 4), np.uint8)
    canvas, rng = skia.Surface(image).getCanvas(), np.random.default_rng(4)
    _sky(canvas, 0xFF0B1638, 0xFF3A5A8C)
    canvas.drawCircle(158, 70, 24, _paint(0xFFF4F1D8))
    for x, top, wide in ((0, 170, 62), (58, 120, 58), (112, 200, 50), (158, 150, 60)):
        canvas.drawRect(skia.Rect.MakeXYWH(x, top, wide, HEIGHT), _paint(0xFF0A1024))
        for row in range(top + 14, 320, 24):
            for column in range(x + 9, x + wide - 12, 16):
                canvas.drawRect(skia.Rect.MakeXYWH(column, row, 8, 12), _paint(0xFFFFC95C if rng.random() < .4 else 0xFF1C2A4E))
    canvas.drawRect(skia.Rect.MakeXYWH(0, 334, WIDTH, 50), _paint(0xFF141A2C))
    return image


def day() -> np.ndarray:
    """Hills in the sun."""
    image = np.zeros((HEIGHT, WIDTH, 4), np.uint8)
    canvas = skia.Surface(image).getCanvas()
    _sky(canvas, 0xFFFF9A56, 0xFFFFE3A8)
    canvas.drawCircle(64, 128, 34, _paint(0xFFFFF6D6))
    for x, y, r, colour in ((170, 390, 170, 0xFFC4572F), (30, 440, 190, 0xFF8E3B2A), (190, 480, 170, 0xFF5E2723)):
        canvas.drawCircle(x, y, r, _paint(colour))
    canvas.drawRect(skia.Rect.MakeXYWH(150, 206, 7, 46), _paint(0xFF4A1F1B))
    canvas.drawCircle(153, 196, 24, _paint(0xFF6E7F35))
    return image


def make(folder: Path = FOLDER) -> None:
    folder.mkdir(parents=True, exist_ok=True)
    pictures, hold = [night(), day()], round(HOLD * FPS)
    for name in (transitions.CUT, *transitions.ALL):
        half, frames = transitions.half(name, 999, 999, FPS), []
        # There and back, so that it goes round without a jump.
        for a, b in (pictures, pictures[::-1]):
            frames += [a] * hold + [transitions.frame(name, a, b, step, half) for step in range(2 * half)]
        subprocess.run(["ffmpeg", "-y", "-v", "error", "-f", "rawvideo", "-pix_fmt", "rgba", "-s", f"{WIDTH}x{HEIGHT}", "-r", str(FPS), "-i", "-",
                        "-an", "-c:v", "libx264", "-preset", "veryslow", "-crf", "25", "-pix_fmt", "yuv420p", "-movflags", "+faststart",
                        str(folder / f"{name}.mp4")], input=b"".join(frame.tobytes() for frame in frames), check=True)
