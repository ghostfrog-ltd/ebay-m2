"""Drawing tools on Skia: wrapped text, hand-drawn lines that draw themselves, gears, paper."""
import math
import random

import cv2
import numpy as np
import skia

from .motion import clamp
from .style import FPS, Look, colour, font

BOIL_FRAMES = 5  # A hand-drawn line is redrawn slightly differently this often.


def paint(rgb: tuple, alpha: float = 1.0, stroke: float = 0.0) -> skia.Paint:
    result = skia.Paint(AntiAlias=True, Color=colour(rgb, alpha))
    if stroke:
        result.setStyle(skia.Paint.kStroke_Style)
        result.setStrokeWidth(stroke)
        result.setStrokeCap(skia.Paint.kRound_Cap)
        result.setStrokeJoin(skia.Paint.kRound_Join)
    return result


def shadow(alpha: float, blur: float) -> skia.Paint:
    return skia.Paint(AntiAlias=True, Color=skia.Color(0, 0, 0, int(255 * clamp(alpha))),
                      MaskFilter=skia.MaskFilter.MakeBlur(skia.kNormal_BlurStyle, max(.1, blur)))


# --- text

def wrap(text: str, face: skia.Font, width: float) -> list:
    lines, line = [], ""
    for word in text.split():
        longer = f"{line} {word}".strip()
        if line and face.measureText(longer) > width:
            lines.append(line)
            line = word
        else:
            line = longer
    return lines + [line] if line else lines


def fit(text: str, families: tuple, bold: bool, width: float, height: float, largest: float, smallest: float):
    """The biggest size at which the text fits the box. Returns the font, its lines and the line height."""
    size = largest
    while True:
        face = font(families, size, bold)
        lines = wrap(text, face, width)
        step = size * 1.18
        fits = len(lines) * step <= height and all(face.measureText(line) <= width for line in lines)
        if fits or size <= smallest:
            return face, lines, step
        size = max(smallest, size * .94)


def text_block(canvas, text: str, families: tuple, bold: bool, box: tuple, largest: float, rgb: tuple,
               alpha: float = 1.0, align: str = "centre", smallest: float = 14) -> tuple:
    """Text in a box, centred up and down. Returns the box it really filled."""
    left, top, right, bottom = box
    face, lines, step = fit(text, families, bold, right - left, bottom - top, largest, smallest)
    height = len(lines) * step
    y = top + (bottom - top - height) / 2 + step * .78
    brush = paint(rgb, alpha)
    widest = 0.0
    for line in lines:
        width = face.measureText(line)
        widest = max(widest, width)
        x = left if align == "left" else left + (right - left - width) / 2
        canvas.drawString(line, x, y, face, brush)
        y += step
    x = left if align == "left" else left + (right - left - widest) / 2
    start = top + (bottom - top - height) / 2
    return x, start, x + widest, start + height


# --- hand-drawn lines

def _wobble(points: list, amount: float, seed: int) -> list:
    rng = random.Random(seed)
    return [(x + rng.uniform(-amount, amount), y + rng.uniform(-amount, amount)) for x, y in points]


def _dense(points: list, gap: float) -> list:
    dense = [points[0]]
    for (x0, y0), (x1, y1) in zip(points, points[1:]):
        steps = max(1, int(math.hypot(x1 - x0, y1 - y0) / gap))
        dense += [(x0 + (x1 - x0) * i / steps, y0 + (y1 - y0) * i / steps) for i in range(1, steps + 1)]
    return dense


def partial(points: list, progress: float) -> list:
    """The first part of a line, by length."""
    if progress >= 1:
        return points
    lengths = [math.hypot(b[0] - a[0], b[1] - a[1]) for a, b in zip(points, points[1:])]
    left = sum(lengths) * clamp(progress)
    result = [points[0]]
    for (a, b), length in zip(zip(points, points[1:]), lengths):
        if left <= 0:
            break
        share = min(1.0, left / length) if length else 1.0
        result.append((a[0] + (b[0] - a[0]) * share, a[1] + (b[1] - a[1]) * share))
        left -= length
    return result


def smooth(points: list, closed: bool = False) -> skia.Path:
    path = skia.Path()
    if len(points) < 2:
        return path
    path.moveTo(*points[0])
    for a, b in zip(points[1:], points[2:]):
        path.quadTo(a[0], a[1], (a[0] + b[0]) / 2, (a[1] + b[1]) / 2)
    path.lineTo(*points[-1])
    if closed:
        path.close()
    return path


def sketch(canvas, points: list, rgb: tuple, width: float, index: int, progress: float = 1.0, seed: int = 0,
           alpha: float = 1.0) -> None:
    """A line drawn by hand up to `progress`, gently boiling from frame to frame."""
    if progress <= 0 or len(points) < 2:
        return
    line = _wobble(_dense(points, width * 9), width * .22, seed * 1009 + index // BOIL_FRAMES)
    canvas.drawPath(smooth(partial(line, progress)), paint(rgb, alpha, width))


def rounded(box: tuple, radius: float) -> list:
    """Points round a rounded box, clockwise from the top left."""
    left, top, right, bottom = box
    points = []
    for cx, cy, start in ((right - radius, top + radius, -90), (right - radius, bottom - radius, 0),
                          (left + radius, bottom - radius, 90), (left + radius, top + radius, 180)):
        points += [(cx + radius * math.cos(math.radians(start + a)), cy + radius * math.sin(math.radians(start + a)))
                   for a in range(0, 91, 15)]
    return points + [points[0]]


def ring(x: float, y: float, radius: float) -> list:
    return [(x + radius * math.cos(a / 40 * math.tau - 1.9), y + radius * math.sin(a / 40 * math.tau - 1.9))
            for a in range(43)]


def arrow_head(canvas, points: list, rgb: tuple, size: float, alpha: float = 1.0) -> None:
    (x1, y1) = points[-1]
    (x0, y0) = points[max(0, len(points) - 4)]
    angle = math.atan2(y1 - y0, x1 - x0)
    head = skia.Path()
    head.moveTo(x1 + size * .35 * math.cos(angle), y1 + size * .35 * math.sin(angle))
    for turn in (2.5, -2.5):
        head.lineTo(x1 + size * math.cos(angle + turn), y1 + size * math.sin(angle + turn))
    head.close()
    canvas.drawPath(head, paint(rgb, alpha))


def curve(start: tuple, end: tuple, bend: float) -> list:
    """A bowed line between two points; bend is how far it leans, as a share of its length."""
    mx, my = (start[0] + end[0]) / 2, (start[1] + end[1]) / 2
    dx, dy = end[0] - start[0], end[1] - start[1]
    cx, cy = mx - dy * bend, my + dx * bend
    return [((1 - t) ** 2 * start[0] + 2 * (1 - t) * t * cx + t * t * end[0],
             (1 - t) ** 2 * start[1] + 2 * (1 - t) * t * cy + t * t * end[1]) for t in (i / 24 for i in range(25))]


# --- gears

def gear(x: float, y: float, teeth: int, module: float, angle: float) -> skia.Path:
    """A gear with its teeth centred on angle + n / teeth turns. Pitch radius is module * teeth / 2."""
    pitch = module * teeth / 2
    outer, root = pitch + module * .92, pitch - module * 1.12
    path = skia.Path()
    step = math.tau / teeth
    for i in range(teeth):
        middle = angle + i * step
        for share, radius in ((-.315, root), (-.245, pitch), (-.125, outer), (.125, outer), (.245, pitch), (.315, root)):
            px, py = x + radius * math.cos(middle + share * step), y + radius * math.sin(middle + share * step)
            path.moveTo(px, py) if path.isEmpty() else path.lineTo(px, py)
    path.close()
    path.setFillType(skia.PathFillType.kEvenOdd)
    hole = max(module * 1.3, pitch * .16)
    path.addCircle(x, y, hole)
    if pitch > module * 9:
        # Lightening holes make the turning easy to see.
        for i in range(5):
            a = angle + i * math.tau / 5
            path.addCircle(x + pitch * .56 * math.cos(a), y + pitch * .56 * math.sin(a), pitch * .15)
    return path


# --- paper and pictures

def paper(look: Look, width: int, height: int) -> np.ndarray:
    """The background: paper colour, uneven like real paper, with a grid for the blueprint."""
    rng = np.random.default_rng(7)
    blotch = cv2.resize(rng.normal(0, 1, (9, 9)).astype(np.float32), (width, height), interpolation=cv2.INTER_CUBIC)
    page = np.array(look.paper, np.float32) + blotch[..., None] * (look.grain * .6)
    image = np.dstack([np.clip(page, 0, 255), np.full((height, width), 255, np.float32)]).astype(np.uint8)
    image = np.ascontiguousarray(image)
    if look.grid:
        canvas = skia.Surface(image).getCanvas()
        gap = min(width, height) / 18
        for i in range(int(max(width, height) / gap) + 2):
            brush = paint(look.faint, .9 if i % 4 == 0 else .45, 2 if i % 4 == 0 else 1)
            canvas.drawLine(i * gap, 0, i * gap, height, brush)
            canvas.drawLine(0, i * gap, width, i * gap, brush)
    return image


class Finish:
    """Film grain and darker corners over the whole picture, so drawings and images sit together."""

    def __init__(self, look: Look, width: int, height: int):
        rng = np.random.default_rng(11)
        noise = [np.repeat(rng.normal(0, look.grain, (height, width, 1)), 3, axis=2) for _ in range(4 if look.film else 1)]
        alpha = np.zeros((height, width, 1), np.int16)
        self.noise = [np.ascontiguousarray(np.dstack([n.astype(np.int16), alpha])) for n in noise]
        ys, xs = np.mgrid[-1:1:height * 1j, -1:1:width * 1j]
        fall = 1 - look.vignette * np.clip((xs ** 2 + ys ** 2 - .55) / 1.45, 0, 1) ** 1.3
        self.mask = np.ascontiguousarray(np.dstack([fall.astype(np.float32)] * 3 + [np.ones_like(fall, np.float32)]))

    def apply(self, image: np.ndarray, index: int) -> np.ndarray:
        shaded = cv2.multiply(image, self.mask, dtype=cv2.CV_8U)
        return cv2.add(shaded, self.noise[(index // 4) % len(self.noise)], dtype=cv2.CV_8U)


def load_picture(path: str) -> np.ndarray:
    picture = cv2.imread(path, cv2.IMREAD_COLOR)
    if picture is None:
        raise RuntimeError(f"The picture could not be read: {path}")
    return cv2.cvtColor(picture, cv2.COLOR_BGR2RGBA)


def camera(picture: np.ndarray, width: int, height: int, zoom: float, cx: float, cy: float) -> np.ndarray:
    """
    The picture filling the frame, seen from a camera looking at (cx, cy), 0 to 1 across the picture, at a zoom.
    Moves by fractions of a pixel, so slow moves do not judder, and never shows past the edge.
    """
    ph, pw = picture.shape[:2]
    scale = max(width / pw, height / ph) * max(1.0, zoom)
    half_w, half_h = width / scale / 2, height / scale / 2
    x = clamp(cx * pw, half_w, pw - half_w)
    y = clamp(cy * ph, half_h, ph - half_h)
    matrix = np.float32([[scale, 0, width / 2 - x * scale], [0, scale, height / 2 - y * scale]])
    return cv2.warpAffine(picture, matrix, (width, height), flags=cv2.INTER_LINEAR, borderMode=cv2.BORDER_REPLICATE)


def picture_point(picture: np.ndarray, width: int, height: int, zoom: float, cx: float, cy: float, x: float, y: float):
    """Where a point of the picture is on screen for the same camera."""
    ph, pw = picture.shape[:2]
    scale = max(width / pw, height / ph) * max(1.0, zoom)
    half_w, half_h = width / scale / 2, height / scale / 2
    px = clamp(cx * pw, half_w, pw - half_w)
    py = clamp(cy * ph, half_h, ph - half_h)
    return width / 2 + (x * pw - px) * scale, height / 2 + (y * ph - py) * scale


def seconds(index: int) -> float:
    return index / FPS
