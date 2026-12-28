# GhostFrog_YoutubeStudio: from idea to finished video

**GhostFrog → YouTube → Episodes.** Each episode goes through these steps and stops at every one marked ✔ until a
person presses the button. Nothing is uploaded by itself. One that was never published can be deleted from the list, with
its files and 3D scenes (`Removal`).

title, topic and shape → you paste the script in → scenes from Claude's JSON ✔ → a picture of each person
and place (Cast & Places, `Assets`), which every other picture is made from → a picture of each scene → short clips,
made in Midjourney or on the Mac ✔ → the renderer makes the video ✔ → you upload it → you review how it did ✔

The script, the scenes, the clip plan and the 3D scene, which is optional and not used in the video, are made with an AI outside Magento and pasted in, so an episode costs nothing in API credit.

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

## Two kinds of video

An episode's first step sets its kind, shape, length, style and who makes the pictures.

- **Explainer**: one narrator, with diagrams, charts and pictures. `ScriptPrompt`, `ShotPrompt` and `ShotList`.
- **People talking** (`story`) and **one voice** over the pictures (`voice`): short shots, cut like a music video.
  `StoryPrompt`, `Lines` and `StoryShots`. The
  script is a line to a paragraph, "Name: what they say", and Claude gives each person a look and a voice, kept behind the
  scenes. The look goes into every picture they are in.

Two of Claude write these scripts. The script writer works out what each person wants, hides and sounds like, tries three ways in and
writes the best; the script editor then reads it back and fixes what nobody would say. Both prompts are settings, under Studio
Configuration, and a video can have its own. The rules the code depends on are in `StoryPrompt` and always added. Put no
quotable example lines in the prompts: they turn up in every script. At the script step, saying what to change changes only that.

In a story the voice carries on over the cuts: shots with the same `take` are spoken in one go and only the picture is cut. A
`joined` shot is the next person speaking over the same picture, and `same_as` shows an earlier shot's picture again. Claude is
given a number of shots and new pictures to keep to, as every new picture is work for someone.

The scenes of a story or a one-voice video are made without the API. The Scenes tab has the scene writer's prompt (a setting, which a video can
override) and the script, to copy into a chat with Claude, and a box for the JSON it gives back. Generate, in the toolbar, turns that into scenes
(`SceneJson`): the words always come from the script, and nothing changes when the JSON is broken or does not match it. The layout of the JSON is in
the prompt.

An episode has a tab for each step, open at any time: Topic, Script, Scenes, 3D Scene, Video, Upload and Review. The script is broken into scenes of about 12 seconds, each with one
picture as the reference for how it looks. (In the code a scene is still called a shot.) What Claude and the Mac are told is
a setting for five of them (`Config::PROMPTS`): the script writer, the script editor, the scenes, the 3D scene and the video. A video can have its own version,
on the tab where that work is seen. The half of the writer's, the editor's and the 3D scene's that the code depends on is in `StoryPrompt` and `FilmPack`, and always added.

Each picture shows somebody already in the middle of doing something. "Copy for Midjourney" gives the prompt for one;
Midjourney is always used by hand. Footage is made from them by LTX-2.5 (`movement.py`, installed in `ghostfrog-animate` beside the project), about 2 minutes of work for
a second of video, and each clip is taken in as soon as it is done. A picture that has not been made to move sits still in the video; nothing pans over it.

## 3D scenes

An episode has one 3D scene that plays all of it (`Films`, `Film`). An AI makes it outside Magento, without the API. "Download the zip" on the 3D Scene tab gives
it everything (`FilmPack`): the instructions from the tab, what the player can do, the layout of the JSON, the scenes, the script, the pictures and the 3D there is.
It comes back as `pub/media/ghostfrog_youtube/episodes/<id>/scene.json`, saved there by Claude Code or by the paste box and Generate, and is taken in when the page is
opened (`Films::collect`). `FilmJson` checks it first and says what is wrong in words to give back to the AI. When an episode gets new scenes the old file is put
aside. The video does not use it: it is made from the clips.

**GhostFrog → YouTube → 3D Scenes** makes single scenes that belong to no episode. Say what happens and Claude builds it, then say what to change. Each answer takes about 20 to 30
seconds and 6 to 8 US cents, and the browser makes the clip by itself, without the renderer.

A scene is a plain list: `Model/Scene/Spec.php` says what may be in it, and puts right anything that is not. `Prompt` explains it
to Claude, and `Director` asks. The page's code is in
`view/adminhtml/web/js/scene/`:

| File | What it does |
|---|---|
| `motion.js` | Where everyone is and how they stand at any moment, from the time alone |
| `stage.js` | Builds the place, things and people, and draws them, with [Three.js](https://threejs.org) |
| `clip.js` | Makes the MP4, frame by frame |
| `editor.js` | The page of a single scene |
| `film.js` | An episode's 3D Scene tab |

To add something Claude can use (an action, a thing, a place or a hairstyle), draw it there, add it to the list in `Spec` and
explain it in `Prompt`; a test compares them. Three.js 0.188.0 and mp4-muxer 5.2.2 are in `js/lib`, both MIT.

## The renderer

Magento runs in a container and cannot reach the Mac's graphics, so drawing and rendering happen in
`renderer/`, a Python program on the Mac. They share the folder `pub/media/ghostfrog_youtube`: Magento leaves a job file in
`jobs/`, and the renderer answers with a status file next to it.

```bash
app/code/GhostFrog/YoutubeStudio/renderer/run check    # what is installed and working
app/code/GhostFrog/YoutubeStudio/renderer/run watch    # leave this running while making videos
app/code/GhostFrog/YoutubeStudio/renderer/run sample sample.mp4 --look blueprint
app/code/GhostFrog/YoutubeStudio/renderer/run styles   # the clips on the Styles page
app/code/GhostFrog/YoutubeStudio/renderer/run transitions # the samples of the transitions, after changing one
app/code/GhostFrog/YoutubeStudio/renderer/run pictures # once: the model that draws the pictures
```

When it is off, the episode page says so and gives the command to start it. `run watch` and `run check` leave that command
in `start.txt`, and `renderer.json` says every 15 seconds that it is on.

It needs `ffmpeg` and `uv` from Homebrew. The first run installs its Python packages into
`~/.cache/ghostfrog-renderer` (about 1 GB, outside the project so DDEV does not copy them) and downloads the voice.

- **Clips**: the video model does one simple thing well for about 5 seconds and falls apart when asked for more, so on the Video tab
  each scene is split into short clips, planned by Claude in a chat like the scenes. Each clip goes through three stages, and only
  what is ticked is made again: a starting picture (FLUX, with the scene's picture as the example), a rough clip (the first half of
  LTX, all the movement at half size), and full size (the second half, on the very same clip: the `.safetensors` file next to a rough
  clip is what it carries on from). The `whole` job does every stage of each clip without stopping, for overnight; one that fails does
  not stop the rest. Both models are in `ghostfrog-animate` beside the project. See `ClipList`, `ClipJson`,
  `movement.py` and `renderer/ltx/clip.py`, which uses inside parts of ltx-2-mlx 0.19.1: check it when that is updated.
- **Voice**: [Kokoro](https://huggingface.co/hexgrad/Kokoro-82M), on the Mac, Apache 2.0. It also gives the time of
  every word, which is what the captions and the diagrams follow.
- **Pictures**: [Z-Image-Turbo](https://huggingface.co/Tongyi-MAI/Z-Image-Turbo), on the Mac, Apache 2.0, through
  [mflux](https://github.com/mflux-community/mflux). `run pictures` installs both, about 33 GB, in `ghostfrog-models` beside the
  project. It ignores lists of what to leave out, so a style's prompt says what it is, and a
  style in one colour has a `tint` that our own code applies to each picture. Without it, upload your own on
  the episode page.
- **Splash screen**: `splash.py` draws the GhostFrog emblem and name, the glitch and the sound, all in code. It goes at the start, or
  after the first line, or nowhere: see Studio Configuration.
- **Captions**: small and plain, a whole phrase at a time, in one of the styles in `captions.py`, chosen under Studio Configuration.
  No boxes, thick outlines or words lighting up: they make a video look cheap.
- **Transitions**: chosen between two scenes on the Scenes tab and kept with the second one, so they move along with it. Drawn by `transitions.py`, half in
  each scene, so the length stays the same. To add one, draw it there, name it in `Model/Rendering/Transitions.php` and run `run transitions` for its sample.
- **Drawing**: Skia and OpenCV, in place of the plan's cairo, which has no ready-made Mac package.
- **Mixer**: a story's picture (`render/picture.mp4`) and voices (`render/voices.flac`, with `sheet.json` saying who speaks when) are
  made apart. The Mixer tab plays them with the settings on the page; Finish the video sends a `mix` job, which takes seconds.
  `web/js/mixer.js` and `renderer/ghostfrog_renderer/mixer.py` do the same sums: change both. A new voice, speed or depth is spoken again.
- **Ending**: the words on the black after a story, from the `ending` in the pasted scenes or typed on the Ending tab, kept in the episode's
  `mixer` JSON. The `mix` job puts them in place of the black at the end of `picture.mp4`, so new words never need the video made again.
  `ending.py`, `web/js/ending.js` and `studio.css` have the same sizes and times: change them together. The player on the Mixer tab stops before it.
- **Changing a published video**: Change this video, on the Video, Mixer, Ending and Review tabs, takes it back to the Mixer (`reopen`). YouTube cannot
  swap a video, so the new one is approved, uploaded and given its link like any other.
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
cd app/code/GhostFrog/YoutubeStudio/renderer && UV_PROJECT_ENVIRONMENT=~/.cache/ghostfrog-renderer/venv PYTHONPATH=. uv run --extra voice python -m pytest
```
