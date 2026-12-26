# GhostFrog_YoutubeStudio: from idea to finished video

**GhostFrog → YouTube → Episodes.** Each episode goes through these steps and stops at every one marked ✔ until a
person presses the button. Nothing is uploaded by itself.

topic ✔ → Claude writes the script and checks its facts ✔ → Claude plans the shots → the Mac draws the pictures ✔ →
the renderer makes the video ✔ → you upload it → you review how it did ✔

Claude's work runs in cron, within the YouTube module's monthly budget. A script costs roughly 10 to 50 US cents.

## Styles

**GhostFrog → YouTube → Styles** shows every way a video can look, and which one new episodes start with. An episode's
style is chosen at its first step and sets the colours, the fonts and how its pictures are drawn. The styles are in
`renderer/ghostfrog_renderer/styles.json`, which both Magento and the renderer read, and their colours and fonts in
`style.py`. To add one, add it to both.

**Stick men** need no pictures: `stickmen.py` draws them moving. Claude plans who does what (`ShotPrompt`), from a fixed list
of actions, moods, things to hold and places. To add one, draw it there and add its name to both lists; a test compares
them. The other styles get their pictures from the picture model.

The clips on the page are made by `run styles`, or by `run watch` when it has nothing else to do. A clip is made again when
its style changes, and once the picture model can add the drawing that was missing.

## 3D scenes

**GhostFrog → YouTube → 3D Scenes** blocks out a shot in simple 3D: who is where at which second, what they do, and where
the camera is. Change it on the page by dragging on the map or typing in the lists, watch it with the slider, then make a
1080 x 1920 clip. The browser makes the clip itself in a few seconds, so the renderer does not need to be running. Clips are
kept in `pub/media/ghostfrog_youtube/scenes/<scene>/` and never replaced. They do not go into episodes yet.

A scene is a plain list (`Model/Scene/Spec.php` says what may be in it and puts right anything that is not). The page's code
is in `view/adminhtml/web/js/scene/`:

| File | What it does |
|---|---|
| `motion.js` | Where everyone is and how they stand at any moment, from the time alone |
| `stage.js` | Builds the room, furniture and people, and draws them, with [Three.js](https://threejs.org) |
| `clip.js` | Makes the MP4, frame by frame |
| `editor.js` | The page: map, lists, undo, saving |

To add something people can do, add it to `ACTIONS` in `motion.js` and in `Spec`. Furniture is the same, with `FURNITURE` in
`stage.js` and its size on the map in `editor.js`. Three.js 0.188.0 and mp4-muxer 5.2.2 are in `js/lib`, both MIT.

## The renderer

Magento runs in a container and cannot reach the Mac's graphics, so drawing and rendering happen in
`renderer/`, a Python program on the Mac. They share the folder `pub/media/ghostfrog_youtube`: Magento leaves a job file in
`jobs/`, and the renderer answers with a status file next to it.

```bash
app/code/GhostFrog/YoutubeStudio/renderer/run check    # what is installed and working
app/code/GhostFrog/YoutubeStudio/renderer/run watch    # leave this running while making videos
app/code/GhostFrog/YoutubeStudio/renderer/run sample sample.mp4 --look blueprint
app/code/GhostFrog/YoutubeStudio/renderer/run styles   # the clips on the Styles page
app/code/GhostFrog/YoutubeStudio/renderer/run pictures # once: the model that draws the pictures
```

It needs `ffmpeg` and `uv` from Homebrew. The first run installs its Python packages into
`~/.cache/ghostfrog-renderer` (about 1 GB, outside the project so DDEV does not copy them) and downloads the voice.

- **Voice**: [Kokoro](https://huggingface.co/hexgrad/Kokoro-82M), on the Mac, Apache 2.0. It also gives the time of
  every word, which is what the captions and the diagrams follow.
- **Pictures**: [Z-Image-Turbo](https://huggingface.co/Tongyi-MAI/Z-Image-Turbo), on the Mac, Apache 2.0, through
  [mflux](https://github.com/mflux-community/mflux). `run pictures` installs both, about 33 GB, in `ghostfrog-models` beside the
  project. It ignores lists of what to leave out, so a style's prompt says what it is, and a
  style in one colour has a `tint` that our own code applies to each picture. Without it, upload your own on
  the episode page.
- **Drawing**: Skia and OpenCV, in place of the plan's cairo, which has no ready-made Mac package.
- **Music**: put files in `pub/media/ghostfrog_youtube/music` and choose one with the pictures. It drops while the narrator
  speaks.

| Shot | What it shows |
|---|---|
| title | Words arriving one at a time |
| image, closeup | A picture under a slow camera move; a close-up rings and names a detail |
| people | Stick men acting something out, in that style only |
| diagram | Boxes that appear as they are named, joined by arrows with movement along them |
| gears | 2 to 4 gears that really mesh and turn at the right speeds |
| bars | Bars that grow while their numbers count up |
| source | The proof: a fact with its source |

To add a kind of shot: draw it in `renderer/ghostfrog_renderer/shots.py`, then add its name to `ShotPrompt::TYPES` and
say in that prompt when to use it.

## Tests

```bash
node --test app/code/GhostFrog/YoutubeStudio/Test/Js/motion.test.mjs
ddev exec vendor/bin/phpunit -c dev/tests/unit/phpunit.xml.dist app/code/GhostFrog/YoutubeStudio/Test/Unit
cd app/code/GhostFrog/YoutubeStudio/renderer && UV_PROJECT_ENVIRONMENT=~/.cache/ghostfrog-renderer/venv uv run --extra voice pytest
```
