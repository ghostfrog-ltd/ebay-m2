"""The GhostFrog splash screen, as before a game or a film: the emblem and the name on black, then a glitch, a flash and gone."""
import math
from functools import lru_cache

import cv2
import numpy as np
import skia

from . import draw
from .motion import clamp, ease, ease_out, since
from .style import FPS, Frame, font

LENGTH = 2.6
# Seconds: the emblem flickers on, the name lands, it breaks up, turns inside out, and blurs away.
EMBLEM, NAME, BREAK, FLASH, AWAY = .22, .62, 1.72, 1.86, 2.08
RED, BLUE = (255, 40, 62), (40, 190, 255)
FALLBACK = ("Avenir Next", "Helvetica Neue", "Arial")


FINE = 1000  # Shapes are worked out this much larger, as joining and cutting them is only exact to about a pixel.


def _outline(line: skia.Path, width: float, cap=skia.Paint.kButt_Cap) -> skia.Path:
    line.transform(skia.Matrix.Scale(FINE, FINE))
    solid = skia.Path()
    skia.Paint(Style=skia.Paint.kStroke_Style, StrokeWidth=width * FINE, StrokeCap=cap, StrokeMiter=8).getFillPath(line, solid)
    return solid


@lru_cache(maxsize=1)
def emblem() -> skia.Path:
    """A ghost with a frog's eyes, about 2 across, around the middle."""
    def circle(x, y, r):
        path = skia.Path()
        path.addCircle(x * FINE, y * FINE, r * FINE)
        return path

    def oval(x, y, w, h):
        path = skia.Path()
        path.addOval(skia.Rect.MakeXYWH((x - w) * FINE, (y - h) * FINE, w * 2 * FINE, h * 2 * FINE))
        return path

    body = skia.Path()
    # A cloth hanging off a frog's wide head, drawn in at the neck and torn along the bottom.
    body.moveTo(0, -.6)
    body.cubicTo(.52, -.6, .98, -.42, .98, -.06)
    body.cubicTo(.98, .16, .72, .22, .7, .46)
    body.cubicTo(.69, .7, .76, .95, .88, 1.2)
    body.lineTo(.56, 1.0)
    body.lineTo(.4, 1.36)
    body.lineTo(.17, 1.06)
    body.lineTo(-.04, 1.5)
    body.lineTo(-.22, 1.06)
    body.lineTo(-.46, 1.3)
    body.lineTo(-.57, .99)
    body.lineTo(-.88, 1.16)
    body.cubicTo(-.76, .93, -.69, .7, -.7, .46)
    body.cubicTo(-.72, .22, -.98, .16, -.98, -.06)
    body.cubicTo(-.98, -.42, -.52, -.6, 0, -.6)
    body.close()
    body.transform(skia.Matrix.Scale(FINE, FINE))
    shape = body
    for side in (-1, 1):
        shape = skia.Op(shape, circle(side * .56, -.52, .34), skia.kUnion_PathOp)
    for side in (-1, 1):
        # Heavy lids: the top of each eye is cut off on a slope towards the nose.
        eye, lid = circle(side * .56, -.5, .235), skia.Path()
        lid.moveTo(side * .9, -.9)
        lid.lineTo(side * .9, -.665)
        lid.lineTo(side * .2, -.53)
        lid.lineTo(side * .2, -.9)
        lid.close()
        lid.transform(skia.Matrix.Scale(FINE, FINE))
        eye = skia.Op(eye, lid, skia.kDifference_PathOp)
        shape = skia.Op(shape, eye, skia.kDifference_PathOp)
        # A frog's pupil lies on its side.
        shape = skia.Op(shape, oval(side * .55, -.47, .13, .045), skia.kUnion_PathOp)
    # The mouth of a real frog: very wide, and not amused.
    mouth = skia.Path()
    mouth.moveTo(-.8, .07)
    mouth.cubicTo(-.5, -.04, -.25, -.02, 0, -.0)
    mouth.cubicTo(.25, -.02, .5, -.04, .8, .07)
    shape = skia.Op(shape, _outline(mouth, .06, skia.Paint.kRound_Cap), skia.kDifference_PathOp)
    shape.transform(skia.Matrix.Scale(1 / FINE, 1 / FINE))
    return shape


# Our own letters, as centre lines in a box 1 by 1: wide and square with the corners cut off.
L, R_, C, K = .1, .9, .17, .13
STROKES = {
    "G": [[(R_, .33), (R_, L + C), (R_ - C, L), (L + C, L), (L, L + C), (L, R_ - C), (L + C, R_), (R_ - C, R_), (R_, R_ - C), (R_, .53), (.52, .53)]],
    "H": [[(L, 0), (L, 1)], [(R_, 0), (R_, 1)], [(L, .5), (R_, .5)]],
    "O": [[(L + C, L), (R_ - C, L), (R_, L + C), (R_, R_ - C), (R_ - C, R_), (L + C, R_), (L, R_ - C), (L, L + C), None]],
    "S": [[(R_, .275), (R_, L + C), (R_ - C, L), (L + C, L), (L, L + C), (L, .5 - K), (L + K, .5), (R_ - K, .5), (R_, .5 + K), (R_, R_ - C),
           (R_ - C, R_), (L + C, R_), (L, R_ - C), (L, .725)]],
    "T": [[(0, L), (1, L)], [(.5, L), (.5, 1)]],
    "F": [[(L, 0), (L, 1)], [(L, L), (1, L)], [(L, .54), (.84, .54)]],
    "R": [[(L, 0), (L, 1)], [(L, L), (R_ - C, L), (R_, L + C), (R_, .58 - K), (R_ - K, .58), (L, .58)], [(.52, .58), (.9, 1)]],
}
STEP = 1.2     # From one letter to the next, in letter widths.
WIDE = 1.12    # A letter's width for its height.


@lru_cache(maxsize=4)
def wordmark(text: str, width: float) -> tuple:
    """The name filling a width, from 0, 0. Returns the shape and its height. A name with other letters is set in a font."""
    text, whole = text.upper().replace(" ", ""), skia.Path()
    if text and all(letter in STROKES for letter in text):
        each = width / (len(text) * STEP - (STEP - 1))
        tall = each / WIDE
        for n, letter in enumerate(text):
            for points in STROKES[letter]:
                line = skia.Path()
                line.moveTo(*points[0])
                for point in points[1:]:
                    line.close() if point is None else line.lineTo(*point)
                solid = _outline(line, .2)
                solid.transform(skia.Matrix().setScale(each, tall).postTranslate(n * STEP * each * FINE, 0))
                whole = skia.Op(whole, solid, skia.kUnion_PathOp)
        whole.transform(skia.Matrix.Scale(1 / FINE, 1 / FINE))
        return whole, tall
    face = font(FALLBACK, 100, True)
    blob = skia.Path()
    face.setSize(100 * width / max(1, face.measureText(text)))
    x = 0.0
    for glyph, step in zip(face.textToGlyphs(text), face.getWidths(face.textToGlyphs(text))):
        path = face.getPath(glyph)
        if path is not None:
            path.offset(x, face.getSize() * .72)
            blob.addPath(path)
        x += step
    return blob, face.getSize() * .72


def _still(frame: Frame, name: str, small: str, emblem_on: float, name_on: float, zoom: float) -> np.ndarray:
    """The plain screen in shades of grey."""
    image = np.zeros((frame.height, frame.width, 4), np.uint8)
    canvas = skia.Surface(image).getCanvas()
    u = frame.unit
    canvas.translate(frame.width / 2, frame.height * (.46 if frame.upright else .47))
    canvas.scale(zoom, zoom)
    size = u * (16 if frame.upright else 14)
    canvas.save()
    canvas.translate(0, -size * .98)
    canvas.scale(size, size)
    canvas.drawPath(emblem(), draw.paint((255, 255, 255), emblem_on))
    canvas.restore()
    if name_on > 0:
        width = u * (76 if frame.upright else 78)
        shape, tall = wordmark(name, width)
        canvas.save()
        canvas.translate(0, size * .78 + tall / 2)
        land = 1 + .22 * (1 - ease_out(name_on))
        canvas.scale(land, land)
        canvas.translate(-width / 2, -tall / 2)
        canvas.drawPath(shape, draw.paint((255, 255, 255), min(1, name_on * 2)))
        canvas.restore()
        if small:
            face = font(FALLBACK, u * 2.5)
            letters, gap = small.upper(), u * 1.1
            total = sum(face.measureText(letter) + gap for letter in letters) - gap
            x = -total / 2
            for letter in letters:
                canvas.drawString(letter, x, size * .78 + tall + u * 6.5, face, draw.paint((255, 255, 255), .7 * name_on))
                x += face.measureText(letter) + gap
    return image[:, :, 0].copy()


def _split(grey: np.ndarray, by: float) -> np.ndarray:
    """Red one way and blue the other, as on a badly tuned screen."""
    n = int(round(by))
    return np.dstack([np.roll(grey, -n, 1), grey, np.roll(grey, n, 1)])


def _tear(image: np.ndarray, amount: float, rng) -> np.ndarray:
    """Bands of the picture jump sideways."""
    out, height, width = image.copy(), *image.shape[:2]
    for _ in range(int(4 + 10 * amount)):
        top, tall = int(rng.uniform(.25, .72) * height), int(rng.uniform(.003, .035) * height)
        out[top:top + tall] = np.roll(out[top:top + tall], int(rng.normal(0, .09 * amount) * width), 1)
    return out


def _dust(image: np.ndarray, frame: Frame, strength: float, rng) -> None:
    """Faint red and blue scratches of data near the edges."""
    canvas = skia.Surface(image).getCanvas()
    for _ in range(26):
        x, y = rng.uniform(0, frame.width), rng.choice([rng.uniform(.04, .27), rng.uniform(.7, .96)]) * frame.height
        long, tint = rng.exponential(frame.unit * 7), RED if rng.random() < .75 else BLUE
        for part in range(int(rng.integers(1, 6))):
            canvas.drawRect(skia.Rect.MakeXYWH(x + part * long * .24, y, long * .16, max(1, frame.unit * rng.uniform(.08, .3))),
                            draw.paint(tint, strength * rng.uniform(.15, .8)))


def picture(frame: Frame, name: str, small: str, index: int) -> np.ndarray:
    """One frame of it, RGBA."""
    t, u = index / FPS, frame.unit
    rng = np.random.default_rng(1000 + index // 2)   # The mess changes every other frame, so the eye can catch it.
    flicker = 0.0 if t < EMBLEM else 1.0 if t > EMBLEM + .24 else (.9, .1, .55, 0, 1, .35, 1, .7)[int((t - EMBLEM) * FPS) % 8]
    grey = _still(frame, name, small, flicker, since(t, NAME, .16), 1 + .035 * clamp(t / LENGTH))
    landing, breaking = 1 - since(t, NAME, .3) if t >= NAME else 0, since(t, BREAK, FLASH - BREAK)
    leaving = since(t, AWAY, LENGTH - AWAY - .1)
    twitch = 1.18 <= t < 1.25
    image = _split(grey, u * (3.2 * landing ** 2 + .9 * twitch + (1.1 if FLASH <= t < AWAY else 2.6 * breaking) + 2.5 * leaving))
    if breaking > 0 or twitch or landing > .5:
        image = _tear(image, .35 if twitch or landing > .5 and breaking == 0 else .12 if FLASH <= t < AWAY else .5 + breaking, rng)
    if FLASH <= t < AWAY:
        # Inside out: black on white, with the lines of an old screen in the glow around the name.
        glow = cv2.GaussianBlur(grey, (0, 0), u * 2.2)[:, :, None].astype(np.float32) / 255
        lines = .5 + .5 * (np.arange(frame.width)[None, :, None] % max(4, int(u * .8)) < u * .4)
        image = np.clip((255 - image.astype(np.float32)) * (1 - .55 * glow * lines), 0, 255).astype(np.uint8)
    if leaving > 0:
        image = cv2.GaussianBlur(image, (0, 0), sigmaX=.1 + u * 5 * ease(leaving), sigmaY=.1 + u * 1.6 * ease(leaving))
        image = (image * (1 - ease(leaving))).astype(np.uint8)
    image = np.ascontiguousarray(np.dstack([image, np.full(image.shape[:2], 255, np.uint8)]))
    if not FLASH <= t < AWAY:
        _dust(image, frame, (.25 + .6 * (t < NAME or breaking > 0) + .3 * twitch) * (1 - leaving), rng)
    return image


def sound(rate: int) -> np.ndarray:
    """A rush of air into a deep hit, a little static, then the picture tearing."""
    rng, t = np.random.default_rng(7), np.arange(int(LENGTH * rate)) / rate
    noise = rng.normal(0, 1, len(t))
    smooth = np.convolve(noise, np.ones(24) / 24, "same")
    out = .5 * smooth * np.where(t < NAME, (t / NAME) ** 4, 0)
    after = np.clip(t - NAME, 0, None)
    pitch = 2 * math.pi * np.cumsum(40 + 55 * np.exp(-after * 14)) / rate
    out += (t >= NAME) * (.95 * np.sin(pitch) * np.exp(-after * 2.6) + .35 * noise * np.exp(-after * 60) + .16 * smooth * 3 * np.exp(-after * 5))
    for start, end, loud, often in ((EMBLEM, EMBLEM + .26, .3, .02), (1.18, 1.25, .3, .05), (BREAK, AWAY, .5, .12)):
        inside = (t >= start) & (t < end)
        held = np.repeat(rng.uniform(-1, 1, len(t) // 60 + 1), 60)[:len(t)]    # Coarse steps, like a broken signal.
        gate = np.repeat(rng.random(len(t) // 700 + 1) < .6, 700)[:len(t)]
        out += inside * gate * loud * (.35 * held + (rng.random(len(t)) < often) * noise * .5)
    late = np.clip(t - AWAY, 0, None)
    out += .3 * (t >= AWAY) * np.sin(2 * math.pi * 46 * late) * np.exp(-late * 7)
    fade = np.clip((LENGTH - t) / .12, 0, 1)
    return (out * fade / max(1e-6, float(np.abs(out).max())) * .85).astype(np.float32)
