# GhostFrog_YoutubeStudio: from idea to finished video

**GhostFrog → YouTube → Episodes.** Each episode goes through these steps and stops at every one marked ✔ until a
person presses the button. Nothing is uploaded by itself.

topic ✔ → Claude writes the script and checks its facts ✔ → Claude plans the shots → Draw Things draws the pictures ✔ →
the renderer makes the video ✔ → you upload it → you review how it did ✔

Claude's work runs in cron, within the YouTube module's monthly budget. A script costs roughly 10 to 50 US cents.

## The renderer

Magento runs in a container and cannot reach the Mac's graphics or Draw Things, so drawing and rendering happen in
`renderer/`, a Python program on the Mac. They share the folder `pub/media/ghostfrog_youtube`: Magento leaves a job file in
`jobs/`, and the renderer answers with a status file next to it.

```bash
app/code/GhostFrog/YoutubeStudio/renderer/run check    # what is installed and working
app/code/GhostFrog/YoutubeStudio/renderer/run watch    # leave this running while making videos
app/code/GhostFrog/YoutubeStudio/renderer/run sample sample.mp4 --look blueprint
```

It needs `ffmpeg` and `uv` from Homebrew. The first run installs its Python packages into
`~/.cache/ghostfrog-renderer` (about 1 GB, outside the project so DDEV does not copy them) and downloads the voice.

- **Voice**: [Kokoro](https://huggingface.co/hexgrad/Kokoro-82M), on the Mac, Apache 2.0. It also gives the time of
  every word, which is what the captions and the diagrams follow.
- **Pictures**: the Draw Things app with its API server on (HTTP, port 7860) and a model whose licence allows
  commercial use. Without it, upload your own on the episode page.
- **Drawing**: Skia and OpenCV, in place of the plan's cairo, which has no ready-made Mac package.
- **Music**: put files in `pub/media/ghostfrog_youtube/music` and choose one with the pictures. It drops while the narrator
  speaks.

| Shot | What it shows |
|---|---|
| title | Words arriving one at a time |
| image, closeup | A picture under a slow camera move; a close-up rings and names a detail |
| diagram | Boxes that appear as they are named, joined by arrows with movement along them |
| gears | 2 to 4 gears that really mesh and turn at the right speeds |
| bars | Bars that grow while their numbers count up |
| source | The proof: a fact with its source |

To add a kind of shot: draw it in `renderer/ghostfrog_renderer/shots.py`, then add its name to `ShotPrompt::TYPES` and
say in that prompt when to use it. Looks (colours, fonts) are in `style.py`.

## Tests

```bash
ddev exec vendor/bin/phpunit -c dev/tests/unit/phpunit.xml.dist app/code/GhostFrog/YoutubeStudio/Test/Unit
cd app/code/GhostFrog/YoutubeStudio/renderer && UV_PROJECT_ENVIRONMENT=~/.cache/ghostfrog-renderer/venv uv run --extra voice pytest
```
