"""One function per kind of shot. Each draws one moment of it on top of the paper."""
import math
from dataclasses import dataclass, field
from urllib.parse import urlparse

import numpy as np
import skia

from . import draw, stickmen
from .motion import clamp, cues, ease, ease_out, gear_angles, number, pop, since
from .style import FPS, Frame, Look, font


@dataclass
class Scene:
    """Everything a shot needs to draw itself."""
    frame: Frame
    look: Look
    shot: dict
    words: list            # (text, start, end) in seconds from the start of the shot
    duration: float
    channel: str = ""
    picture: np.ndarray | None = None
    memo: dict = field(default_factory=dict)

    def cues(self) -> list:
        if "cues" not in self.memo:
            self.memo["cues"] = cues([item["label"] for item in self.shot.get("items", [])], self.words, self.duration)
        return self.memo["cues"]


def render(scene: Scene, image: np.ndarray, index: int) -> np.ndarray:
    """Draws frame `index` of the shot over the paper in `image` and returns the picture."""
    kind = scene.shot["type"]
    if kind in ("image", "closeup"):
        if scene.picture is not None:
            return _picture(scene, image, index)
        kind = "missing"
    canvas = skia.Surface(image).getCanvas()
    if kind == "people":
        _people(canvas, scene, index)
        return image
    _backdrop(canvas, scene, index)
    {"title": _title, "diagram": _diagram, "gears": _gears, "bars": _bars, "source": _source,
     "missing": _missing, "end": _end}[kind](canvas, scene, index)
    return image


def _backdrop(canvas, scene: Scene, index: int) -> None:
    """Big faint shapes drifting slowly behind the drawing, so it is never a dead background."""
    f, t = scene.frame, index / FPS
    brush = draw.paint(scene.look.faint, .55)
    for i, (x, y, size) in enumerate(((.12, .16, 22), (.90, .34, 30), (.22, .86, 34), (.82, .90, 18))):
        radius = size * f.unit
        px = f.width * x + math.sin(t * .23 + i * 2) * f.unit * 4
        py = f.height * y + math.cos(t * .19 + i) * f.unit * 4
        if scene.look.grid:
            canvas.drawPath(draw.gear(px, py, 14 + i * 4, 2 * radius / (14 + i * 4), t * .12 * (1 if i % 2 else -1)),
                            draw.paint(scene.look.faint, .5))
        else:
            canvas.drawCircle(px, py, radius, brush)


def _heading(canvas, scene: Scene, index: int) -> float:
    """A shot's short label along the top. Returns where the space below it starts."""
    left, top, right, _ = scene.frame.area
    text = scene.shot.get("screen_text", "")
    if not text:
        return top
    u, t = scene.frame.unit, index / FPS
    arrive = ease_out(since(t, 0, .45))
    height = u * 13
    box = (left, top - (1 - arrive) * u * 4, right, top - (1 - arrive) * u * 4 + height)
    x0, _, x1, bottom = draw.text_block(canvas, text, scene.look.heading, True, box, u * 6.4, scene.look.ink, arrive)
    line = u * .7
    draw.sketch(canvas, [(x0, bottom + u * 1.4), (x1, bottom + u * 1.1)], scene.look.accent, line, index, since(t, .3, .5), 3)
    return top + height + u * 4


def _title(canvas, scene: Scene, index: int) -> None:
    """Words arriving one after another, with an underline drawn under the last line."""
    f, look, t = scene.frame, scene.look, index / FPS
    left, top, right, bottom = f.area
    u = f.unit
    text = scene.shot.get("screen_text") or " ".join(scene.shot.get("narration", "").split()[:6])
    face, lines, step = draw.fit(text, look.heading, True, right - left, bottom - top, u * 15, u * 5)
    drift = 1 + .035 * ease(t / max(1.0, scene.duration))
    canvas.save()
    canvas.translate(f.width / 2, (top + bottom) / 2)
    canvas.scale(drift, drift)
    canvas.translate(-f.width / 2, -(top + bottom) / 2)
    y = (top + bottom - len(lines) * step) / 2 + step * .78
    space = face.measureText(" ")
    total = sum(len(line.split()) for line in lines)
    gap = min(.14, scene.duration * .4 / max(1, total))
    position = 0
    for number_, line in enumerate(lines):
        x = (f.width - face.measureText(line)) / 2
        start = x
        for word in line.split():
            width = face.measureText(word)
            arrive = since(t, position * gap, .32)
            if arrive > 0:
                canvas.save()
                canvas.translate(x + width / 2, y - step * .3)
                size = pop(arrive)
                canvas.scale(size, size)
                canvas.drawString(word, -width / 2, step * .3, face, draw.paint(look.ink, arrive * 1.6))
                canvas.restore()
            x += width + space
            position += 1
        if number_ == len(lines) - 1:
            draw.sketch(canvas, [(start, y + step * .24), ((start + x) / 2, y + step * .29), (x - space, y + step * .21)],
                        look.accent, u * 1.1, index, since(t, total * gap + .15, .45), 5)
        y += step
    canvas.restore()


def _picture(scene: Scene, image: np.ndarray, index: int) -> np.ndarray:
    """An illustration under a slow camera move. A close-up pushes in on its detail, rings it and names it."""
    f, look, shot = scene.frame, scene.look, scene.shot
    t = index / FPS
    along = ease(t / max(.5, scene.duration))
    fx, fy = shot.get("focus") or (.5, .5)
    # A breath of hand-held sway keeps a still picture alive.
    sway_x, sway_y = math.sin(t * .9) * .0016, math.cos(t * .7) * .0016
    if shot.get("motion") == "still":
        sway_x = sway_y = 0  # Waiting to be turned into footage; it does not pretend to move.
    close = shot["type"] == "closeup"
    if close:
        push = ease(since(t, .25, min(2.2, scene.duration * .6)))
        zoom = 1.04 + push * .62 + .05 * along
        cx, cy = .5 + (fx - .5) * push, .5 + (fy - .5) * push
    else:
        zoom, cx, cy = {
            "in": (1.04 + .16 * along, .5, .5), "out": (1.20 - .16 * along, .5, .5),
            "left": (1.16, .58 - .16 * along, .5), "right": (1.16, .42 + .16 * along, .5),
            "still": (1.0, .5, .5), "up": (1.16, .5, .58 - .16 * along), "down": (1.16, .5, .42 + .16 * along),
        }[shot.get("motion", "in")]
    view = draw.camera(scene.picture, f.width, f.height, zoom, cx + sway_x, cy + sway_y)
    # Never starts from bare paper, which would look like a blink between two pictures.
    appear = 1 if shot.get("cuts") else .4 + .6 * ease(since(t, 0, .25))
    if appear < 1:
        view = np.ascontiguousarray((image * (1 - appear) + view * appear).astype(np.uint8))
    else:
        view = np.ascontiguousarray(view)
    canvas = skia.Surface(view).getCanvas()
    text, u = shot.get("screen_text", ""), f.unit
    if close:
        x, y = draw.picture_point(scene.picture, f.width, f.height, zoom, cx + sway_x, cy + sway_y, fx, fy)
        radius = u * 15
        start = min(2.0, scene.duration * .5)
        draw.sketch(canvas, draw.ring(x, y, radius), (255, 255, 255), u * 1.9, index, since(t, start, .6), 9, .85)
        draw.sketch(canvas, draw.ring(x, y, radius), look.accent, u * 1.1, index, since(t, start, .6), 9)
        if text:
            _tag(canvas, scene, text, x, min(y + radius + u * 7, f.area[3] - u * 3), since(t, start + .45, .35))
    elif text:
        _tag(canvas, scene, text, f.width / 2, f.area[1] + u * 2, since(t, .4, .4))
    return view


def _people(canvas, scene: Scene, index: int) -> None:
    """Stick men doing something in a place, with the label over them."""
    t = index / FPS
    speaking = any(start <= t <= end for _, start, end in scene.words) or not scene.words
    top = scene.frame.area[1] + (scene.frame.unit * 17 if scene.shot.get("screen_text") else 0)
    stickmen.scene(canvas, scene.shot, scene.look, scene.frame, t, index, scene.duration, top, speaking)
    _heading(canvas, scene, index)


def _missing(canvas, scene: Scene, index: int) -> None:
    """In a draft: a card saying what picture goes here."""
    f, look, u = scene.frame, scene.look, scene.frame.unit
    left, top, right, bottom = f.area
    draw.sketch(canvas, draw.rounded((left, top, right, bottom), u * 2), look.second, u * .6, index, 1, 70, .8)
    draw.text_block(canvas, "Picture to come", look.heading, True, (left + u * 5, top + u * 4, right - u * 5, top + u * 14),
                    u * 5.4, look.accent)
    draw.text_block(canvas, scene.shot.get("image_prompt") or "An illustration", look.body, False,
                    (left + u * 6, top + u * 16, right - u * 6, bottom - u * 5), u * 4.6, look.ink, .85)


def _tag(canvas, scene: Scene, text: str, x: float, y: float, arrive: float) -> None:
    """A label on a solid strip, readable over any picture, kept inside the safe area."""
    if arrive <= 0:
        return
    f, look, u = scene.frame, scene.look, scene.frame.unit
    left, _, right, _ = f.area
    face, lines, step = draw.fit(text, look.heading, True, (right - left) * .86, u * 18, u * 5.4, u * 3)
    width = max(face.measureText(line) for line in lines) + u * 5
    height = len(lines) * step + u * 2.6
    x = clamp(x, left + width / 2, right - width / 2)
    canvas.save()
    canvas.translate(x, y)
    size = .7 + .3 * pop(arrive)
    canvas.scale(size, size)
    rect = skia.Rect.MakeXYWH(-width / 2, -height / 2, width, height)
    canvas.drawRoundRect(rect.makeOffset(0, u * .6), u, u, draw.shadow(.35 * arrive, u))
    canvas.drawRoundRect(rect, u, u, draw.paint(look.card, arrive))
    line_y = -height / 2 + u * 1.3 + step * .78
    for line in lines:
        canvas.drawString(line, -face.measureText(line) / 2, line_y, face, draw.paint(look.ink, arrive))
        line_y += step
    canvas.restore()


def _positions(count: int, layout: str, box: tuple, upright: bool) -> tuple:
    """Where a diagram's boxes go: their centres and the size of each."""
    left, top, right, bottom = box
    width, height = right - left, bottom - top
    if layout == "cycle" and count >= 3:
        size = (width * (.34 if upright else .22), height * (.17 if upright else .20))
        rx, ry = (width - size[0]) / 2, (height - size[1]) / 2
        if not upright:
            rx = min(rx, ry * 1.9)
        return [(left + width / 2 + rx * math.sin(i / count * math.tau), top + height / 2 - ry * math.cos(i / count * math.tau))
                for i in range(count)], size
    # A row does not fit an upright picture, so it becomes a column there.
    if upright or layout == "column":
        columns, rows = 1, count
        if not upright and count > 4:
            columns, rows = 2, math.ceil(count / 2)
    else:
        columns, rows = (count, 1) if count <= 4 else (math.ceil(count / 2), 2)
    cell_w, cell_h = width / columns, height / rows
    size = (min(cell_w * (.74 if columns == 1 else .62), width * (.74 if columns == 1 and upright else .34)),
            min(cell_h * (.46 if rows > 1 else .56), height * .30))
    centres = []
    for i in range(count):
        row, column = divmod(i, columns)
        # The second row runs back the other way, so the order can be followed like a snake.
        if row % 2:
            column = columns - 1 - column
        centres.append((left + cell_w * (column + .5), top + cell_h * (row + .5)))
    return centres, size


def _edge(centre: tuple, size: tuple, towards: tuple, gap: float) -> tuple:
    """The point just outside a box on the way to another point."""
    dx, dy = towards[0] - centre[0], towards[1] - centre[1]
    if dx == 0 and dy == 0:
        return centre
    share = min((size[0] / 2 + gap) / abs(dx) if dx else 9e9, (size[1] / 2 + gap) / abs(dy) if dy else 9e9)
    return centre[0] + dx * share, centre[1] + dy * share


def _around(centres: list, size: tuple, a: int, b: int, u: float) -> list | None:
    """An arrow that would run through a box between its ends goes round the side instead. None when nothing is there."""
    (ax, ay), (bx, by) = centres[a], centres[b]
    between = [c for i, c in enumerate(centres) if i not in (a, b)]
    if abs(ax - bx) < 1 and any(abs(x - ax) < 1 and min(ay, by) < y < max(ay, by) for x, y in between):
        side = ax + size[0] / 2
        return draw.curve((side + u * .8, ay), (side + u * 2.4, by), -2 * u * 5.5 / (by - ay))
    if abs(ay - by) < 1 and any(abs(y - ay) < 1 and min(ax, bx) < x < max(ax, bx) for x, y in between):
        edge = ay - size[1] / 2
        return draw.curve((ax, edge - u * .8), (bx, edge - u * 2.4), -2 * u * 9 / (bx - ax))
    return None


def _diagram(canvas, scene: Scene, index: int) -> None:
    """Boxes that draw themselves as they are mentioned, joined by arrows with something moving along them."""
    f, look, t, u = scene.frame, scene.look, index / FPS, scene.frame.unit
    top = _heading(canvas, scene, index)
    left, _, right, bottom = f.area
    items, times = scene.shot["items"], scene.cues()
    centres, size = _positions(len(items), scene.shot.get("layout", "row"), (left, top, right, bottom), f.upright)
    links = scene.shot.get("links") or [{"from": i, "to": i + 1, "label": ""} for i in range(len(items) - 1)]
    pairs = {(link["from"], link["to"]) for link in links}
    for n, link in enumerate(links):
        a, b = link["from"], link["to"]
        start = max(times[a], times[b]) + .1
        drawn = ease(since(t, start, .5))
        if drawn <= 0:
            continue
        # Two arrows between the same boxes bow apart.
        bend = .22 if (b, a) in pairs else (.10 if scene.shot.get("layout") == "cycle" else 0)
        line = _around(centres, size, a, b, u) or draw.curve(
            _edge(centres[a], size, centres[b], u * 1.6), _edge(centres[b], size, centres[a], u * 2.6), bend)
        draw.sketch(canvas, line, look.second, u * .75, index, drawn, 20 + n)
        if drawn > .96:
            draw.arrow_head(canvas, line, look.second, u * 2.6)
            for step in range(2):
                along = ((t - start) * .55 + step / 2) % 1
                x, y = draw.partial(line, along)[-1]
                canvas.drawCircle(x, y, u * .95, draw.paint(look.accent, math.sin(along * math.pi) * 1.6))
        if link.get("label"):
            x, y = line[len(line) // 2]
            face = font(look.body, u * 3.1, False)
            width = face.measureText(link["label"])
            x = clamp(x, width / 2 + u * 2, f.width - width / 2 - u * 2)
            appear = since(t, start + .4, .3)
            canvas.drawRoundRect(skia.Rect.MakeXYWH(x - width / 2 - u, y - u * 2.4, width + u * 2, u * 4.6), u, u,
                                 draw.paint(look.paper, appear * .92))
            canvas.drawString(link["label"], x - width / 2, y + u * 1.1, face, draw.paint(look.ink, appear))
    latest = max((time for time in times if time <= t), default=None)
    for n, (item, (x, y), start) in enumerate(zip(items, centres, times)):
        arrive = since(t, start, .4)
        if arrive <= 0:
            continue
        now = start == latest
        canvas.save()
        canvas.translate(x, y)
        scale = (.8 + .2 * pop(arrive)) * (1 + (.025 * math.sin((t - start) * 5) if now and t - start < 2.5 else 0))
        canvas.scale(scale, scale)
        box = (-size[0] / 2, -size[1] / 2, size[0] / 2, size[1] / 2)
        radius = min(u * 2.4, size[1] * .3)
        rect = skia.Rect.MakeLTRB(*box)
        canvas.drawRoundRect(rect.makeOffset(u * .4, u * .9), radius, radius, draw.shadow(.22 * arrive, u * 1.1))
        canvas.drawRoundRect(rect, radius, radius, draw.paint(look.accent if now else look.card, arrive))
        draw.sketch(canvas, draw.rounded(box, radius), look.ink, u * .6, index, since(t, start, .55), 40 + n)
        draw.text_block(canvas, item["label"], look.heading, True, (box[0] + u * 2, box[1] + u, box[2] - u * 2, box[3] - u),
                        u * 5.2, look.on_accent if now else look.ink, arrive, smallest=u * 2)
        canvas.restore()


def _gear_layout(teeth: list, box: tuple, upright: bool) -> tuple:
    """Gear centres, the bearing from each to the next, and the module that makes the train fill the box."""
    # However it zigzags best to come out biggest, without one gear running into the next but one.
    return max((_train(teeth, box, upright, swing / 20) for swing in range(0, 17)), key=lambda train: train[2])


def _train(teeth: list, box: tuple, upright: bool, swing: float) -> tuple:
    left, top, right, bottom = box
    bearings = [(math.pi / 2 if upright else 0) + (swing if i % 2 == 0 else -swing) for i in range(len(teeth) - 1)]
    centres = [(0.0, 0.0)]
    for i, bearing in enumerate(bearings):
        gap = (teeth[i] + teeth[i + 1]) / 2
        centres.append((centres[i][0] + gap * math.cos(bearing), centres[i][1] + gap * math.sin(bearing)))
    reach = [z / 2 + 1.2 for z in teeth]
    if any(math.dist(centres[i], centres[j]) < reach[i] + reach[j] for i in range(len(teeth)) for j in range(i + 2, len(teeth))):
        return centres, bearings, 0.0
    x0, x1 = min(c[0] - r for c, r in zip(centres, reach)), max(c[0] + r for c, r in zip(centres, reach))
    y0, y1 = min(c[1] - r for c, r in zip(centres, reach)), max(c[1] + r for c, r in zip(centres, reach))
    module = min((right - left) / (x1 - x0), (bottom - top) / (y1 - y0))
    ox = (left + right) / 2 - (x0 + x1) / 2 * module
    oy = (top + bottom) / 2 - (y0 + y1) / 2 * module
    return [(ox + x * module, oy + y * module) for x, y in centres], bearings, module


def _gears(canvas, scene: Scene, index: int) -> None:
    """Gears that really mesh, each turning at the speed its teeth give it."""
    f, look, t, u = scene.frame, scene.look, index / FPS, scene.frame.unit
    top = _heading(canvas, scene, index)
    left, _, right, bottom = f.area
    items = scene.shot["items"]
    teeth = [int(round(item["value"])) for item in items]
    centres, bearings, module = _gear_layout(teeth, (left, top, right, bottom - u * 7), f.upright)
    # The smallest gear does about a turn every two seconds, whatever the train.
    speed = math.pi * min(teeth) / teeth[0]
    angles = gear_angles(teeth, bearings, speed * (t - .6 + .6 * math.exp(-t / .6)))
    for n, (item, (x, y), angle) in enumerate(zip(items, centres, angles)):
        arrive = ease_out(since(t, n * .18, .4))
        path = draw.gear(x, y, teeth[n], module, angle)
        canvas.save()
        canvas.translate(u * .4, u * 1.0)
        canvas.drawPath(path, draw.shadow(.25 * arrive, u))
        canvas.restore()
        canvas.drawPath(path, draw.paint(look.accent if n == 0 else look.second if n % 2 else look.card, arrive))
        canvas.drawPath(path, draw.paint(look.ink, arrive, u * .45))
        # A dot on one tooth, to count turns by.
        pitch = module * teeth[n] / 2
        canvas.drawCircle(x + pitch * .84 * math.cos(angle), y + pitch * .84 * math.sin(angle), max(u * .7, module * .55),
                          draw.paint(look.ink, arrive))
    label = " : ".join(f"{item['label']} {teeth[n]}" if item["label"] else str(teeth[n]) for n, item in enumerate(items))
    draw.text_block(canvas, label + " teeth", look.heading, True, (left, bottom - u * 6, right, bottom), u * 4.6, look.ink,
                    since(t, .5, .4), smallest=u * 2)


def _bars(canvas, scene: Scene, index: int) -> None:
    """Bars growing as they are mentioned, with the number counting up."""
    f, look, t, u = scene.frame, scene.look, index / FPS, scene.frame.unit
    top = _heading(canvas, scene, index)
    left, _, right, bottom = f.area
    items, times = scene.shot["items"], scene.cues()
    most = max(item["value"] for item in items)
    unit = scene.shot.get("unit", "")
    unit = unit if unit.startswith("%") else f" {unit}" if unit else ""
    row = (bottom - top) / len(items)
    thick = min(row * .42, u * 11)
    for n, (item, start) in enumerate(zip(items, times)):
        grow = ease_out(since(t, start, .9))
        y = top + row * (n + .5)
        label_y = y - thick / 2 - u * 1.3
        face = font(look.body, min(u * 4.4, row * .26), True)
        canvas.drawString(item["label"], left, label_y, face, draw.paint(look.ink, since(t, start - .1, .3)))
        value_face = font(look.heading, min(u * 5.2, thick * .8), True)
        text = number(item["value"]) + unit
        room = value_face.measureText(text) + u * 3
        length = max(0.0, (right - left - room) * item["value"] / most * grow)
        canvas.drawRoundRect(skia.Rect.MakeXYWH(left, y - thick / 2 + u, right - left - room, thick), u, u,
                             draw.paint(look.faint, .6 * since(t, start - .1, .3)))
        canvas.drawRoundRect(skia.Rect.MakeXYWH(left, y - thick / 2 + u, max(length, u * .6), thick), u, u,
                             draw.paint(look.accent if item["value"] == most else look.second, min(1, grow * 4)))
        whole = abs(item["value"] - round(item["value"])) < 1e-9
        shown = item["value"] * grow if grow < 1 else item["value"]
        shown = number(round(shown) if whole else round(shown, 1)) + unit
        canvas.drawString(shown, left + length + u * 1.4, y + u + value_face.getSize() * .35, value_face,
                          draw.paint(look.ink, min(1, grow * 3)))


def _source(canvas, scene: Scene, index: int) -> None:
    """The proof: the fact on a card with a highlighter drawn through it, and where it comes from."""
    f, look, t, u = scene.frame, scene.look, index / FPS, scene.frame.unit
    left, top, right, bottom = f.area
    source = scene.shot.get("source") or {}
    arrive = ease_out(since(t, 0, .5))
    height = min(bottom - top, u * 62)
    middle = (top + bottom) / 2 + (1 - arrive) * u * 18
    box = (left, middle - height / 2, right, middle + height / 2)
    canvas.save()
    canvas.rotate(-1.1 + .5 * ease(t / max(1, scene.duration)), f.width / 2, middle)
    rect = skia.Rect.MakeLTRB(*box)
    canvas.drawRoundRect(rect.makeOffset(u * .8, u * 1.8), u * 1.4, u * 1.4, draw.shadow(.32 * arrive, u * 2.2))
    canvas.drawRoundRect(rect, u * 1.4, u * 1.4, draw.paint(look.card, arrive))
    inner = (left + u * 6, box[1] + u * 7, right - u * 6, box[3] - u * 16)
    text = scene.shot.get("screen_text") or scene.shot.get("narration", "")
    face, lines, step = draw.fit(text, look.heading, True, inner[2] - inner[0], inner[3] - inner[1], u * 7.4, u * 2.6)
    y = (inner[1] + inner[3] - len(lines) * step) / 2
    for n, line in enumerate(lines):
        sweep = ease(since(t, .7 + n * .4, .45))
        width = face.measureText(line)
        if sweep > 0:
            canvas.drawRect(skia.Rect.MakeXYWH(inner[0] - u, y + step * .16, (width + u * 2) * sweep, step * .78),
                            draw.paint(look.accent, .30))
        canvas.drawString(line, inner[0], y + step * .78, face, draw.paint(look.ink, arrive))
        y += step
    host = urlparse(source.get("url", "")).netloc.removeprefix("www.")
    canvas.drawLine(inner[0], box[3] - u * 13, inner[2], box[3] - u * 13, draw.paint(look.faint, arrive, u * .3))
    draw.text_block(canvas, "Source: " + (source.get("title") or host), look.body, True,
                    (inner[0], box[3] - u * 12.4, inner[2], box[3] - u * 6.4), u * 3.4, look.ink, arrive, "left", u * 1.8)
    if host and source.get("title"):
        draw.text_block(canvas, host, look.body, False, (inner[0], box[3] - u * 6.4, inner[2], box[3] - u * 2.4), u * 2.8,
                        look.second, arrive, "left", u * 1.6)
    canvas.restore()


def _end(canvas, scene: Scene, index: int) -> None:
    """The last card. In a long video it leaves two spaces for YouTube's end screen."""
    f, look, t, u = scene.frame, scene.look, index / FPS, scene.frame.unit
    left, top, right, bottom = f.area
    if f.upright:
        draw.text_block(canvas, scene.channel, look.heading, True, (left, top, right, bottom), u * 13, look.ink,
                        ease(since(t, 0, .4)))
        return
    draw.text_block(canvas, scene.channel, look.heading, True, (left, top, right, top + u * 20), u * 12, look.ink,
                    ease(since(t, 0, .4)))
    width = (right - left) * .46
    height = width * 9 / 16
    y = top + u * 25
    for n, x in enumerate((left, right - width)):
        draw.sketch(canvas, draw.rounded((x, y, x + width, y + height), u * 2), look.second, u * .7, index,
                    ease(since(t, .2 + n * .2, .9)), 60 + n)


def end_shot(frame: Frame) -> dict:
    """Added after the last shot; nothing is said over it. YouTube's end screen needs at least five seconds."""
    return {"id": "end", "type": "end", "narration": "", "screen_text": "", "items": [], "links": [],
            "seconds": 1.4 if frame.upright else 8.0}

