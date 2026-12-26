"""Makes one clip with LTX-2.5, in LTX's own Python. The request is JSON on stdin; see ghostfrog_renderer/movement.py.

LTX works in two stages: all the movement at half size, then the detail at full size, which takes most of the time. A rough
clip is the first stage on its own, kept in a file, so that the second stage can be done later on the very same clip."""
import json
import sys

import mlx.core as mx
from ltx_pipelines_mlx.distilled import DistilledPipeline, Stage1Result
from ltx_pipelines_mlx.utils.types import ImageConditioningInput


def main() -> None:
    ask = json.load(sys.stdin)
    pipe = DistilledPipeline(model_dir=ask["model"], low_memory=True)
    pipe.verbose, pipe.generate_audio = False, False
    request = dict(prompt=ask["prompt"], height=ask["height"], width=ask["width"], num_frames=ask["frames"], frame_rate=ask["rate"],
                   seed=ask["seed"], images=[ImageConditioningInput.at(ask["picture"], 0, 1.0)])
    if ask["rough"]:
        stage, *_ = pipe._stage1(**request, stage1_steps=None, image=None, prompt_relay=None, generated_keyframes=0, enable_teacache=False)
        mx.save_safetensors(ask["stage"], {"video": stage.video_tokens, "audio": stage.audio_tokens, "size": mx.array(stage.latent_dims)})
        video = pipe.video_patchifier.unpatchify(stage.video_tokens, stage.latent_dims)
        audio = pipe.audio_patchifier.unpatchify(stage.audio_tokens)
    else:
        begun = None
        if ask.get("stage"):
            kept = mx.load(ask["stage"])
            # Only these are read when carrying on. The rest is worked out again from the request.
            begun = Stage1Result(video_tokens=kept["video"], audio_tokens=kept["audio"], generated_keyframes=None,
                                 latent_dims=tuple(kept["size"].tolist()), resolved_images=[], video_embeds=None, audio_embeds=None,
                                 relay_mask=None, relay_audio_mask=None, x0_model=None)
        video, audio = pipe.generate_two_stage(**request, stage1=begun)
    pipe._load_decoders()
    pipe._decode_and_save_video(video, audio, ask["output"], frame_rate=ask["rate"])


if __name__ == "__main__":
    main()
