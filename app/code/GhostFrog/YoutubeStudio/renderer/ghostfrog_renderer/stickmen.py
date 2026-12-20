"""
Stick men that move: drawn by code, so they need no pictures. A person is a skeleton whose hands and feet are put
somewhere and whose elbows and knees follow, so any two poses blend, and a foot on the ground stays where it is.
"""
import math
from dataclasses import dataclass, replace

import skia

from . import draw
from .motion import clamp, ease, ease_out, pop, since
from .style import FPS

# What a shot may ask for. Model/Writing/ShotPrompt.php tells Claude about the same ones.
ACTIONS = ("stand", "walk", "run", "jump", "point", "wave", "think", "shrug", "cheer", "talk", "sit", "fall")
MOODS = ("plain", "happy", "sad", "surprised", "angry", "worried")
HOLDS = ("nothing", "box", "book", "phone", "balloon", "umbrella")
SETTINGS = ("plain", "hills", "street", "room", "castle")

# How a thing is carried while the other arm does the acting, unless the action needs this hand.
CARRY = {"box": (.185, -.16), "umbrella": (.17, -.09), "balloon": (.19, -.05), "phone": (.17, -.04), "book": (.17, -.13)}
RAISED = ("point", "wave", "cheer", "shrug", "think", "jump", "run", "fall")

# Lengths as a share of a person's height.
HIP, TORSO, HEAD = .465, .315, .108
LEG, ARM = .2315, .165
STRIDE = {"walk": .60, "run": 1.15}      # Ground covered by two steps.
PLANTED = {"walk": .60, "run": .38}      # Share of a step cycle that a foot spends on the ground.
PACE = {"walk": .62, "run": 1.75}        # Heights a second.


@dataclass(frozen=True)
class Pose:
    """Hands are measured from the shoulders and feet from the ground under the body: forwards, then up."""
    hip: float = HIP
    lean: float = .02
    nod: float = 0.0
    up: float = 0.0              # The whole body off the ground.
    roll: float = 0.0            # Falling over, in radians.
    near_hand: tuple = (.085, -.295)
    far_hand: tuple = (-.085, -.295)
    near_foot: tuple = (.075, 0.0)
    far_foot: tuple = (-.075, 0.0)


def blend(a: Pose, b: Pose, share: float) -> Pose:
    mix = lambda x, y: tuple(mix(p, q) for p, q in zip(x, y)) if isinstance(x, tuple) else x + (y - x) * share
    return Pose(**{name: mix(getattr(a, name), getattr(b, name)) for name in Pose.__dataclass_fields__})


def joint(a: tuple, b: tuple, length: float, bend: float) -> tuple:
    """The elbow or knee between two ends, each bone `length` long, and the end itself, pulled in if out of reach."""
    dx, dy = b[0] - a[0], b[1] - a[1]
    if math.hypot(dx, dy) < 1e-6:
        dx = 1e-6
    far = math.hypot(dx, dy)
    if far > length * 1.998:
        b = (a[0] + dx / far * length * 1.998, a[1] + dy / far * length * 1.998)
        dx, dy, far = b[0] - a[0], b[1] - a[1], length * 1.998
    out = math.sqrt(max(0.0, length ** 2 - (far / 2) ** 2)) * bend
    return ((a[0] + b[0]) / 2 - dy / far * out, (a[1] + b[1]) / 2 + dx / far * out), b


# --- what they do

def step(gait: str, gone: float, half: float) -> tuple:
    """Where a foot is after its owner has gone this far. On the ground it moves back exactly as fast as they go on."""
    down = PLANTED[gait]
    reach = STRIDE[gait] * down / 2
    phase = (gone / STRIDE[gait] + half) % 1
    if phase < down:
        return reach - phase / down * reach * 2, 0.0
    share = (phase - down) / (1 - down)
    return -reach + ease(share) * reach * 2, math.sin(share * math.pi) * (.07 if gait == "walk" else .19)


def going(gait: str, gone: float) -> Pose:
    turn = gone / STRIDE[gait] * math.tau
    swing = math.cos(turn + .5)
    feet = {"near_foot": step(gait, gone, 0), "far_foot": step(gait, gone, .5)}
    if gait == "run":
        return Pose(hip=.422 + .022 * math.cos(turn * 2 + .6), lean=.26, nod=-.10,
                    near_hand=(.10 - .17 * swing, -.12 - .05 * swing), far_hand=(.10 + .17 * swing, -.12 + .05 * swing), **feet)
    return Pose(hip=.447 + .008 * math.cos(turn * 2), lean=.07, near_hand=(.02 - .15 * swing, -.285),
                far_hand=(.02 + .15 * swing, -.285), **feet)


def doing(action: str, t: float) -> Pose:
    """The pose `t` seconds into an action. Walking and running are in going()."""
    rest = Pose(hip=HIP - .004 + .004 * math.sin(t * 2.4))
    if action == "point":
        jab = .5 + .5 * math.cos(min(t, 1.2) * 10) * math.exp(-t * 3)
        return replace(rest, lean=.07, nod=-.10, near_hand=(.29 + .03 * jab, .15 + .012 * math.sin(t * 3)), far_hand=(-.10, -.17))
    if action == "wave":
        return replace(rest, lean=-.02, near_hand=(.225 + .07 * math.sin(t * 9), .21))
    if action == "think":
        return replace(rest, lean=.03, nod=.10 + .05 * math.sin(t * 1.1), near_hand=(.115, .03), far_hand=(.10, -.16))
    if action == "shrug":
        lift = .5 - .5 * math.cos(min(t, 2.4) / 1.2 * math.tau) if t < 2.4 else 0
        return replace(rest, hip=rest.hip + .008 * lift, nod=.10 * lift, near_hand=(.235, -.10 + .06 * lift),
                       far_hand=(-.235, -.10 + .06 * lift))
    if action == "cheer":
        hop = abs(math.sin(t * 5.2))
        return replace(rest, up=.07 * hop, hip=HIP - .02 * (1 - hop), near_hand=(.215, .21 + .04 * hop),
                       far_hand=(-.215, .21 + .04 * hop))
    if action == "talk":
        return replace(rest, lean=.04, nod=.035 * math.sin(t * 3.1), near_hand=(.21 + .05 * math.sin(t * 2.7), -.10 + .06 * math.sin(t * 4.3)),
                       far_hand=(.03 + .07 * math.sin(t * 1.9 + 1), -.20 + .05 * math.sin(t * 3.3)))
    if action == "sit":
        return replace(rest, hip=.245, lean=-.04, near_hand=(.16, -.20), far_hand=(.13, -.21), near_foot=(.25, 0), far_foot=(.19, 0))
    if action == "jump":
        return _jump(rest, t % 1.7)
    if action == "fall":
        # Trips, goes over backwards, bounces once, and stays down.
        over = clamp(t / .55) ** 2
        bounce = math.sin(clamp((t - .55) / .3) * math.pi) * .16
        lying = clamp((t - .9) / .4)
        arms = .10 * math.sin(t * 17) * (1 - lying)
        return Pose(roll=-(over * 1.50 - bounce), up=.03 * over, lean=-.05, nod=-.1 * over,
                    near_hand=(.20 + arms - .08 * lying, .12 - .38 * lying), far_hand=(-.16 + arms + .21 * over, .16 + .13 * lying),
                    near_foot=(.16, .06 * over), far_foot=(-.02, .12 * over))
    return rest


def _jump(rest: Pose, t: float) -> Pose:
    """Down, up and land, each running into the next."""
    down, air = .28, .62
    low = replace(rest, hip=HIP - .15, lean=.22, near_hand=(-.08, -.26), far_hand=(-.14, -.24))
    if t < down:
        return blend(rest, low, math.sin(t / down * math.pi / 2))
    share = min(1.0, (t - down) / air)
    tuck = math.sin(share * math.pi)
    flying = replace(rest, up=.34 * 4 * share * (1 - share), near_hand=(.22, .02 + .18 * tuck), far_hand=(-.22, .02 + .18 * tuck),
                     near_foot=(.09, .09 * tuck), far_foot=(-.06, .05 * tuck))
    if t < down + air:
        return blend(replace(low, up=flying.up), flying, ease(share / .3))
    after = t - down - air
    landed = replace(rest, hip=HIP - .09 * math.sin(clamp(after / .36) * math.pi))
    return blend(flying, landed, ease(after / .2))


# --- one person

@dataclass
class Person:
    action: str
    mood: str
    holds: str
    says: str
    x: float             # Where they end up.
    ground: float
    height: float
    facing: int          # 1 looks right, -1 left.
    start: float         # When they do their action.
    tint: tuple
    ours: bool = False   # Our own character, in a flat cap and round glasses.
    stays: bool = False  # Walks on the spot while the scenery goes past.

    def gone(self, t: float) -> float:
        """How far they have walked, in heights, slowing to a stop at their place."""
        return PACE[self.action] * t

    def at(self, t: float, width: float) -> tuple:
        """Their feet's place on the ground and their pose."""
        stand = doing("stand", t)
        if self.action in PACE:
            if self.stays:
                return self.x, going(self.action, self.gone(t))
            # From just outside the picture, on the side they have their back to.
            edge = -self.height * .3 if self.facing > 0 else width + self.height * .3
            whole = abs(self.x - edge) / self.height
            here = min(whole, self.gone(t))
            still = since(t, whole / PACE[self.action] - .12, .3)
            return edge + self.facing * here * self.height, blend(going(self.action, here), stand, ease(still))
        return self.x, blend(stand, doing(self.action, max(0.0, t - self.start)), ease(since(t, self.start, .3)))


def person(canvas, who: Person, look, t: float, index: int, width: float, speaking: bool) -> tuple:
    """Draws one person. Returns where their mouth is, for a speech bubble."""
    x, pose = who.at(t, width)
    h, d, line = who.height, who.facing, who.height * .036
    seed = int(who.x) % 97
    # The shadow stays on the ground and shrinks as they leave it.
    shrink = 1 - clamp(pose.up * 1.3, 0, .6)
    long = 1 + 1.6 * clamp(abs(pose.roll) / 1.5)
    canvas.drawOval(skia.Rect.MakeXYWH(x - h * .15 * shrink * long - d * h * .42 * clamp(abs(pose.roll) / 1.5), who.ground - h * .012,
                                       h * .30 * shrink * long, h * .035), draw.paint(look.ink, .16 * shrink))
    canvas.save()
    canvas.translate(x, who.ground - pose.up * h)
    canvas.rotate(math.degrees(pose.roll) * d)

    spot = lambda forward, up: (forward * h * d, -up * h)
    hip = (0.0, pose.hip)
    shoulder = (math.sin(pose.lean) * TORSO, pose.hip + math.cos(pose.lean) * TORSO)
    tilt = pose.lean + pose.nod
    head = (shoulder[0] + math.sin(tilt) * (HEAD + .035), shoulder[1] + math.cos(tilt) * (HEAD + .035))
    arm_from = (shoulder[0], shoulder[1] - .025)

    def limb(start: tuple, end: tuple, length: float, bend: float, shade: float = 1.0) -> tuple:
        middle, end = joint(start, end, length, bend)
        points = draw._wobble([spot(*start), spot(*middle), spot(*end)], line * .10, seed + index // draw.BOIL_FRAMES)
        path = skia.Path()
        path.moveTo(*points[0])
        # Nearly straight bones with a soft bend, like a quick pen stroke.
        path.quadTo(*_towards(points[0], points[1], .86), *_towards(points[1], points[2], .14))
        path.lineTo(*points[2])
        canvas.drawPath(path, draw.paint(_mix(look.ink, look.paper, 1 - shade), 1, line))
        return end

    if who.action == "sit" and t >= who.start:
        _stool(canvas, look, h, line, since(t, who.start, .3))
    reach = lambda hand: (arm_from[0] + hand[0], arm_from[1] + hand[1])
    bend = lambda hand: -1 if hand[0] >= 0 else 1
    far_hand = limb(arm_from, reach(pose.far_hand), ARM, bend(pose.far_hand), .72)
    for foot, shade in ((pose.far_foot, .72), (pose.near_foot, 1.0)):
        ankle = limb(hip, (foot[0], foot[1] + .012), LEG, 1, shade)
        canvas.drawLine(*spot(*ankle), *spot(ankle[0] + .052, ankle[1] - .004 + foot[1] * .12),
                        draw.paint(_mix(look.ink, look.paper, 1 - shade), 1, line))
    # The body carries the person's own colour, to tell them apart.
    canvas.drawLine(*spot(*hip), *spot(*shoulder), draw.paint(look.ink, 1, line * 2.5))
    canvas.drawLine(*spot(*hip), *spot(*shoulder), draw.paint(who.tint, 1, line * 1.6))
    if who.holds == "box" and who.action not in RAISED:
        _box(canvas, look, spot(arm_from[0] + .20, arm_from[1] - .17), h, line)
    near = reach(CARRY[who.holds] if who.holds in CARRY and who.action not in RAISED else pose.near_hand)
    near_hand = limb(arm_from, near, ARM, -1 if near[0] >= arm_from[0] else 1)
    _held(canvas, who, look, spot(*near_hand), h, line, t)
    _face(canvas, who, look, spot(*head), h * HEAD, math.degrees(tilt) * d, line, t, speaking)
    canvas.restore()
    if who.action == "fall":
        _stars(canvas, look, x - d * h * .80, who.ground - h * .24, h, line, t - who.start - .5)
    if who.action == "think":
        _wondering(canvas, look, x + d * h * .20, who.ground - h * 1.03, h, t - who.start)
    up = who.ground - (pose.up + head[1]) * h
    return (x + head[0] * h * d, up) if abs(pose.roll) < .5 else (x - d * h * .8, who.ground - h * .2)


def _towards(a: tuple, b: tuple, share: float) -> tuple:
    return a[0] + (b[0] - a[0]) * share, a[1] + (b[1] - a[1]) * share


def _mix(a: tuple, b: tuple, share: float) -> tuple:
    return tuple(round(p + (q - p) * share) for p, q in zip(a, b))


def _face(canvas, who: Person, look, centre: tuple, r: float, turn: float, line: float, t: float, speaking: bool) -> None:
    """A round head turned a little the way they face, with eyes, brows and a mouth that show the mood."""
    d, mood = who.facing, who.mood if t >= who.start * .6 else "plain"
    if who.action == "fall" and t >= who.start:
        mood = "surprised"
    canvas.save()
    canvas.translate(*centre)
    canvas.rotate(turn)
    canvas.drawCircle(0, 0, r, draw.paint(look.card))
    canvas.drawCircle(0, 0, r, draw.paint(look.ink, 1, line * .86))
    thin = draw.paint(look.ink, 1, line * .62)
    blink = (t + who.x * .013) % 3.3 < .11
    eyes = (d * r * .02, d * r * .56)
    wide = 1.45 if mood == "surprised" else 1
    for n, x in enumerate(eyes):
        if blink:
            canvas.drawLine(x - r * .11, -r * .12, x + r * .11, -r * .12, thin)
        else:
            canvas.drawOval(skia.Rect.MakeXYWH(x - r * .085 * wide, -r * .12 - r * .13 * wide, r * .17 * wide, r * .26 * wide),
                            draw.paint(look.ink))
        # Brows: n is 0 for the eye nearer the ear, 1 for the one nearer the nose's side.
        inner = 1 if n == 0 else -1
        slope = {"angry": .16, "sad": -.15, "worried": -.18}.get(mood, 0) * inner
        if mood in ("angry", "sad", "worried", "surprised"):
            y = -r * (.62 if mood == "surprised" else .46)
            canvas.drawLine(x - d * r * .17, y - r * slope, x + d * r * .17, y + r * slope, thin)
    mx, my = d * r * .30, r * .42
    if speaking:
        tall = r * (.07 + .17 * abs(math.sin(t * 10.5)) * (.6 + .4 * math.sin(t * 3.7)))
        canvas.drawOval(skia.Rect.MakeXYWH(mx - r * .19, my - tall, r * .38, tall * 2), draw.paint(look.ink))
    elif mood == "surprised":
        canvas.drawOval(skia.Rect.MakeXYWH(mx - r * .13, my - r * .16, r * .26, r * .34), draw.paint(look.ink))
    else:
        curve = {"happy": .30, "sad": -.22, "angry": -.12, "worried": -.12}.get(mood, .05) * r
        mouth = skia.Path()
        mouth.moveTo(mx - r * .28, my - curve * .4)
        mouth.quadTo(mx, my + curve, mx + r * .28, my - curve * .4)
        canvas.drawPath(mouth, thin)
    if who.ours:
        for x in eyes:
            canvas.drawCircle(x, -r * .10, r * .30, draw.paint(look.ink, 1, line * .5))
        cap = skia.Path()
        cap.moveTo(-d * r * 1.06, -r * .42)
        cap.cubicTo(-d * r * 1.1, -r * 1.42, d * r * .75, -r * 1.52, d * r * 1.0, -r * .52)
        cap.lineTo(d * r * 1.52, -r * .40)
        cap.close()
        canvas.drawPath(cap, draw.paint(who.tint))
        canvas.drawPath(cap, draw.paint(look.ink, 1, line * .66))
    canvas.restore()


def _held(canvas, who: Person, look, hand: tuple, h: float, line: float, t: float) -> None:
    x, y = hand
    d, pen = who.facing, draw.paint(look.ink, 1, line * .7)
    if who.holds == "book":
        for side in (-1, 1):
            page = skia.Path()
            page.moveTo(x, y - h * .075)
            page.lineTo(x + side * h * .082, y - h * .098)
            page.lineTo(x + side * h * .082, y + h * .004)
            page.lineTo(x, y + h * .026)
            page.close()
            canvas.drawPath(page, draw.paint(look.card if side > 0 else _mix(look.card, look.faint, .6)))
            canvas.drawPath(page, pen)
    elif who.holds == "phone":
        rect = skia.Rect.MakeXYWH(x - h * .026, y - h * .082, h * .052, h * .094)
        canvas.drawRoundRect(rect, h * .01, h * .01, draw.paint(look.second))
        canvas.drawRoundRect(rect, h * .01, h * .01, pen)
    elif who.holds == "balloon":
        bx, by = x + math.sin(t * 1.3) * h * .035 + d * h * .03, y - h * .42
        string = skia.Path()
        string.moveTo(x, y)
        string.quadTo(x - d * h * .03, y - h * .18, bx, by + h * .10)
        canvas.drawPath(string, draw.paint(look.ink, .8, line * .4))
        oval = skia.Rect.MakeXYWH(bx - h * .078, by - h * .10, h * .156, h * .20)
        canvas.drawOval(oval, draw.paint(look.accent))
        canvas.drawOval(oval, pen)
    elif who.holds == "umbrella":
        top = y - h * .42
        canvas.drawLine(x, y + h * .03, x, top, draw.paint(look.ink, 1, line * .6))
        dome = skia.Path()
        dome.moveTo(x - h * .25, top + h * .10)
        dome.cubicTo(x - h * .21, top - h * .08, x + h * .21, top - h * .08, x + h * .25, top + h * .10)
        for n in range(4):
            start = x + h * (.25 - .125 * n)
            dome.quadTo(start - h * .0625, top + h * .06, start - h * .125, top + h * .10)
        dome.close()
        canvas.drawPath(dome, draw.paint(look.second))
        canvas.drawPath(dome, pen)


def _box(canvas, look, centre: tuple, h: float, line: float) -> None:
    rect = skia.Rect.MakeXYWH(centre[0] - h * .095, centre[1] - h * .085, h * .19, h * .17)
    canvas.drawRect(rect, draw.paint(_mix(look.accent, look.card, .45)))
    canvas.drawRect(rect, draw.paint(look.ink, 1, line * .7))
    canvas.drawLine(centre[0], rect.top(), centre[0], rect.top() + h * .06, draw.paint(look.ink, 1, line * .7))


def _stool(canvas, look, h: float, line: float, arrive: float) -> None:
    brush = draw.paint(look.ink, arrive, line * .9)
    top = -h * .225
    for side in (-1, 1):
        canvas.drawLine(side * h * .055, top, side * h * .085, 0, brush)
    canvas.drawLine(-h * .10, top, h * .10, top, draw.paint(look.ink, arrive, line * 1.5))


def _stars(canvas, look, x: float, y: float, h: float, line: float, t: float) -> None:
    """Going round the head of someone who has just landed."""
    if t <= 0:
        return
    for n in range(3):
        a = t * 4.2 + n * math.tau / 3
        sx, sy, r = x + math.cos(a) * h * .16, y + math.sin(a) * h * .045, h * .026
        star = skia.Path()
        for k in range(10):
            turn = k * math.pi / 5 - math.pi / 2
            size = r if k % 2 == 0 else r * .45
            place = sx + math.cos(turn) * size, sy + math.sin(turn) * size
            star.moveTo(*place) if k == 0 else star.lineTo(*place)
        star.close()
        canvas.drawPath(star, draw.paint(look.accent, clamp(t * 4)))


def _wondering(canvas, look, x: float, y: float, h: float, t: float) -> None:
    arrive = pop(since(t, .35, .3))
    if t <= .35:
        return
    canvas.save()
    canvas.translate(x, y + math.sin(t * 2.2) * h * .012)
    canvas.rotate(8 * math.sin(t * 1.7))
    canvas.scale(arrive, arrive)
    face = draw.font(look.heading, h * .17, True)
    canvas.drawString("?", -face.measureText("?") / 2, h * .05, face, draw.paint(look.accent))
    canvas.restore()


# --- the scene

def scene(canvas, shot: dict, look, frame, t: float, index: int, duration: float, top: float, speaking: bool) -> None:
    """Everyone in a shot on their ground, with the place behind them. `top` is where the heading ends."""
    left, _, right, bottom = frame.area
    u = frame.unit
    ground = bottom - u * (5 if frame.upright else 3)
    people = cast(shot, look, frame, duration, top, ground)
    walker = people[0] if people and people[0].stays else None
    gone = walker.gone(t) * walker.height * walker.facing if walker else 0.0
    canvas.save()
    # A slow push in, as if someone held the camera.
    zoom = 1 + .05 * ease(t / max(1.0, duration))
    canvas.translate(frame.width / 2, ground)
    canvas.scale(zoom, zoom)
    canvas.translate(-frame.width / 2, -ground)
    # The castle stands between two people, and beside one.
    _place(canvas, shot.get("setting", "plain"), look, frame, ground, t, gone, .5 if len(people) == 2 else .80)
    mouths = [person(canvas, who, look, t, index, frame.width, who.action == "talk" and speaking and t >= who.start
                     or bool(who.says) and who.start + .3 < t < who.start + .5 + len(who.says) * .07) for who in people]
    canvas.restore()
    slot = (right - left) / max(1, len(people))
    for who, (x, y) in zip(people, mouths):
        if who.says:
            # The camera moved the people, so the bubble follows.
            place = frame.width / 2 + (x - frame.width / 2) * zoom, ground + (y - ground) * zoom
            _bubble(canvas, who, look, frame, place, top, min(slot * .96, u * 60), since(t, who.start + .2, .28))


def cast(shot: dict, look, frame, duration: float, top: float, ground: float) -> list:
    """Puts up to three people side by side, as big as there is room for, acting one after another."""
    left, _, right, _ = frame.area
    u, wanted = frame.unit, shot.get("people") or [{}]
    slot = (right - left) / len(wanted)
    talk = u * (19 if frame.upright else 13) if any(one.get("says") for one in wanted) else u * 3
    raised = any(one.get("action") in ("jump", "cheer", "wave", "think") or one.get("holds") in ("umbrella", "balloon") for one in wanted)
    height = min((ground - top - talk) / (1.22 if raised else 1.02), slot * (1.45 if len(wanted) > 1 else 1.15), u * (66 if frame.upright else 52))
    if any(one.get("action") == "fall" for one in wanted):
        height = min(height, slot * 1.05)  # Room to lie down.
    people = []
    for n, one in enumerate(wanted):
        x = left + slot * (n + .5)
        # Two people look at each other. Anyone else looks to the middle, and one alone looks right.
        facing = 1 if x <= (left + right) / 2 + 1 else -1
        action = one.get("action", "stand")
        if action == "fall":
            x += facing * height * .42  # Goes over backwards, so this is where they end up in the middle.
        people.append(Person(action, one.get("mood", "plain"), one.get("holds", "nothing"), one.get("says", ""), x, ground, height,
                             facing, .25 + n * min(1.1, duration * .55 / len(wanted)), (look.accent, look.second, look.faint)[n % 3],
                             bool(shot.get("character")) and n == 0, len(wanted) == 1 and action in PACE))
    return people


def _bubble(canvas, who: Person, look, frame, mouth: tuple, top: float, widest: float, arrive: float) -> None:
    if arrive <= 0:
        return
    u = frame.unit
    left, _, right, _ = frame.area
    above = mouth[1] - who.height * (HEAD + (.16 if who.action in ("wave", "cheer", "think") else .06))
    face, lines, step = draw.fit(who.says, look.heading, True, widest - u * 5, u * (13 if frame.upright else 9.5), u * 5.2, u * 2.6)
    width = max(face.measureText(line) for line in lines) + u * 5
    height = len(lines) * step + u * 2.8
    x = clamp(mouth[0] + who.facing * u * 3, left + width / 2, right - width / 2)
    y = max(top + height / 2, above - u * 3.5 - height / 2)
    canvas.save()
    tail = (clamp(mouth[0], x - width / 2 + u * 3, x + width / 2 - u * 3), y + height / 2)
    canvas.translate(*tail)
    canvas.scale(pop(arrive), pop(arrive))
    canvas.translate(-tail[0], -tail[1])
    rect = skia.Rect.MakeXYWH(x - width / 2, y - height / 2, width, height)
    bubble = skia.Path()
    bubble.addRoundRect(rect, u * 2.4, u * 2.4)
    point = skia.Path()
    point.moveTo(tail[0] - u * 1.7, tail[1] - u)
    point.lineTo(tail[0] + who.facing * u * .6, tail[1] + u * 3.2)
    point.lineTo(tail[0] + u * 1.7, tail[1] - u)
    point.close()
    whole = skia.Op(bubble, point, skia.PathOp.kUnion_PathOp) or bubble
    canvas.drawPath(whole, draw.paint(look.card))
    canvas.drawPath(whole, draw.paint(look.ink, 1, u * .55))
    line_y = y - len(lines) * step / 2 + step * .78
    for text in lines:
        canvas.drawString(text, x - face.measureText(text) / 2, line_y, face, draw.paint(look.ink))
        line_y += step
    canvas.restore()


# --- places

def _place(canvas, setting: str, look, frame, ground: float, t: float, gone: float, castle: float) -> None:
    """What is behind the people. `gone` is how far someone has walked past it."""
    u, width = frame.unit, frame.width
    soft, softer = _mix(look.paper, look.faint, .95), _mix(look.paper, look.faint, .55)
    line = _mix(look.paper, look.ink, .38)
    if setting in ("hills", "castle"):
        _sky(canvas, look, frame, ground, t, gone)
        _hill(canvas, width, ground, u * 25, gone * .12, 1.15, softer)
        if setting == "castle":
            _castle(canvas, look, frame, width * castle - gone * .12, ground - u * 18, u, t, line)
        _hill(canvas, width, ground, u * 12, gone * .35 + 700, 1.9, soft)
        for x in _along(width, u * 64, gone * .6, u * 20):
            # None in front of the castle.
            if setting == "hills" or abs(x - (width * castle - gone * .12)) > u * 25:
                _tree(canvas, x, ground, u, look, line)
    elif setting == "street":
        _sky(canvas, look, frame, ground, t, gone)
        for n, x in _numbered(width, u * 38, gone * .4):
            _house(canvas, x, ground, u, 24 + n * 37 % 17, look, soft if n % 2 else softer, line)
        for x in _along(width, u * 80, gone * .8, u * 55):
            canvas.drawLine(x, ground, x, ground - u * 34, draw.paint(line, 1, u * .8))
            canvas.drawCircle(x, ground - u * 35, u * 2.2, draw.paint(look.accent, .55))
    elif setting == "room":
        canvas.drawRect(skia.Rect.MakeXYWH(0, ground - u * 9, width, u * 9), draw.paint(softer))
        canvas.drawLine(0, ground - u * 9, width, ground - u * 9, draw.paint(line, .7, u * .4))
        for x in _along(width, u * 120, gone * .7, u * 22):
            _window(canvas, x, ground - u * 52, u, look, softer, line)
            frame_ = skia.Rect.MakeXYWH(x + u * 58, ground - u * 48, u * 20, u * 15)
            canvas.drawRect(frame_, draw.paint(look.card))
            canvas.drawRect(frame_, draw.paint(line, 1, u * .6))
            canvas.drawCircle(x + u * 68, ground - u * 40.5, u * 3.6, draw.paint(look.accent, .4))
    # The ground itself, right across, a little uneven. It moves with the walker.
    canvas.drawRect(skia.Rect.MakeLTRB(-40, ground, width + 40, frame.height + 40), draw.paint(look.faint, .42))
    points = [(x, ground + math.sin((x + gone) / (u * 11)) * u * .22) for x in range(-40, width + 80, 24)]
    canvas.drawPath(draw.smooth(points), draw.paint(look.ink, .9, u * .75))
    if setting != "room":
        for n, x in _numbered(width, u * 23, gone):
            x += n * 53 % 11 * u
            canvas.drawLine(x, ground + u * 2.2, x + u * (3 + n * 29 % 4), ground + u * 2.2, draw.paint(look.ink, .35, u * .5))


def _along(width: float, every: float, gone: float, first: float) -> list:
    """Places for something repeated, for ever, as the scene goes past."""
    start = first - gone
    n = math.floor((-every - start) / every)
    return [start + every * k for k in range(n, n + int(width / every) + 4)]


def _numbered(width: float, every: float, gone: float) -> list:
    n = math.floor((gone - every) / every)
    return [(k % 1000, k * every - gone) for k in range(n, n + int(width / every) + 4)]


def _sky(canvas, look, frame, ground: float, t: float, gone: float) -> None:
    u = frame.unit
    canvas.drawCircle(frame.width * .20, max(frame.height * .20, ground - u * 62), u * 7.5, draw.paint(look.accent, .42))
    for n, x in enumerate(_along(frame.width, u * 85, gone * .05 - t * u * 1.1, u * 60)):
        y = ground - u * (60 + n % 2 * 9)
        for dx, dy, r in ((-5, 0, 4), (0, -2, 5.4), (6, 0, 4.2)):
            canvas.drawCircle(x + dx * u, y + dy * u, r * u, draw.paint(look.faint, .75))


def _hill(canvas, width: float, ground: float, height: float, offset: float, waves: float, rgb: tuple) -> None:
    points = [(x, ground - height * (.62 + .38 * math.sin((x + offset) / 1920 * waves * math.tau)))
              for x in range(-40, width + 80, 24)]
    path = draw.smooth(points)
    path.lineTo(width + 60, ground)
    path.lineTo(-60, ground)
    path.close()
    canvas.drawPath(path, draw.paint(rgb))


def _tree(canvas, x: float, ground: float, u: float, look, line: tuple) -> None:
    canvas.drawLine(x, ground, x, ground - u * 13, draw.paint(line, 1, u * 1.1))
    for dx, dy, r in ((-3.5, 14, 4.6), (3.5, 14.5, 4.8), (0, 19, 5.6)):
        canvas.drawCircle(x + dx * u, ground - dy * u, r * u, draw.paint(_mix(look.paper, look.second, .42)))


def _house(canvas, x: float, ground: float, u: float, tall: int, look, fill: tuple, line: tuple) -> None:
    wide, height = u * 30, u * tall
    canvas.drawRect(skia.Rect.MakeXYWH(x, ground - height, wide, height), draw.paint(fill))
    roof = skia.Path()
    roof.moveTo(x - u * 2, ground - height)
    roof.lineTo(x + wide / 2, ground - height - u * 11)
    roof.lineTo(x + wide + u * 2, ground - height)
    roof.close()
    canvas.drawPath(roof, draw.paint(_mix(look.paper, look.second, .30)))
    pen = draw.paint(line, .8, u * .4)
    canvas.drawPath(roof, pen)
    canvas.drawRect(skia.Rect.MakeXYWH(x, ground - height, wide, height), pen)
    for dx in (4, 19):
        canvas.drawRect(skia.Rect.MakeXYWH(x + dx * u, ground - height + u * 5, u * 7, u * 7), draw.paint(look.card))
        canvas.drawRect(skia.Rect.MakeXYWH(x + dx * u, ground - height + u * 5, u * 7, u * 7), pen)
    canvas.drawRect(skia.Rect.MakeXYWH(x + u * 12, ground - u * 11, u * 6, u * 11), draw.paint(_mix(look.paper, look.accent, .45)))


def _window(canvas, x: float, y: float, u: float, look, sky: tuple, line: tuple) -> None:
    rect = skia.Rect.MakeXYWH(x, y, u * 26, u * 24)
    canvas.drawRect(rect, draw.paint(sky))
    pen = draw.paint(line, 1, u * .7)
    canvas.drawRect(rect, pen)
    canvas.drawLine(rect.centerX(), rect.top(), rect.centerX(), rect.bottom(), pen)
    canvas.drawLine(rect.left(), rect.centerY(), rect.right(), rect.centerY(), pen)


def _castle(canvas, look, frame, x: float, base: float, u: float, t: float, line: tuple) -> None:
    fill, pen = draw.paint(_mix(look.paper, look.second, .34)), draw.paint(line, 1, u * .45)

    def tower(cx: float, wide: float, tall: float) -> None:
        shape = skia.Path()
        shape.moveTo(cx - wide / 2, base + u * 9)
        shape.lineTo(cx - wide / 2, base - tall)
        notch = wide / 5
        for k in range(5):
            edge = base - tall - (notch if k % 2 == 0 else 0)
            shape.lineTo(cx - wide / 2 + notch * k, edge)
            shape.lineTo(cx - wide / 2 + notch * (k + 1), edge)
        shape.lineTo(cx + wide / 2, base + u * 9)
        shape.close()
        canvas.drawPath(shape, fill)
        canvas.drawPath(shape, pen)

    tower(x, u * 24, u * 8)
    tower(x - u * 13, u * 8, u * 17)
    tower(x + u * 13, u * 8, u * 17)
    tower(x, u * 9, u * 24)
    pole = base - u * 25.8
    canvas.drawLine(x, pole, x, pole - u * 8, pen)
    flag = skia.Path()
    flag.moveTo(x, pole - u * 8)
    sway = math.sin(t * 5) * u * .7
    flag.quadTo(x + u * 3.5, pole - u * 8 + sway, x + u * 7.5, pole - u * 6.4 - sway * .5)
    flag.lineTo(x, pole - u * 4)
    flag.close()
    canvas.drawPath(flag, draw.paint(look.accent))
    door = skia.Path()
    door.moveTo(x - u * 2.6, base + u * 9)
    door.lineTo(x - u * 2.6, base + u * 2)
    door.quadTo(x, base - u * 2.4, x + u * 2.6, base + u * 2)
    door.lineTo(x + u * 2.6, base + u * 9)
    door.close()
    canvas.drawPath(door, draw.paint(line))
