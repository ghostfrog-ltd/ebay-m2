"""
Draws pictures with Z-Image-Turbo on this Mac. Run by the renderer, in an environment of its own.

It reads one JSON request: {"model": folder, "width": .., "height": .., "steps": .., "pictures": [{"prompt", "seed", "path"}]}
and writes a line of JSON as each picture is saved, so the model is loaded once for all of them and its memory is
given back when the last one is done.
"""
import json
import os
import sys

# The model is on disk already, so nothing here needs the internet.
os.environ["HF_HUB_OFFLINE"] = "1"


def main() -> None:
    request = json.load(sys.stdin)
    from mflux.models.z_image.variants.z_image import ZImage

    # 8 bits halve the memory and look the same.
    model = ZImage(quantize=8, model_path=request["model"])
    for n, picture in enumerate(request["pictures"]):
        image = model.generate_image(seed=int(picture["seed"]), prompt=picture["prompt"], num_inference_steps=int(request["steps"]),
                                     width=int(request["width"]), height=int(request["height"]))
        # Only the picture: mflux's own save would put the prompt inside the file.
        image.image.save(picture["path"])
        print(json.dumps({"drawn": n}), flush=True)


if __name__ == "__main__":
    main()
