#!/usr/bin/env python3
# Copyright (c) 2026 by Bernard Bel and contributors. Part of the Bol Processor, BSD licence (License.txt at the root).
# Makes a Windows icon (.ico) of sizes 16 to 256 from a PNG image, with the "sips" of MacOS
# (or ImageMagick "magick" elsewhere) to resize it. Each size is stored as PNG (Windows Vista and later).
# Usage: make_ico.py SOURCE.png OUT.ico  - 2026-12-14 - by Claude
import os, shutil, struct, subprocess, sys, tempfile

source, out = sys.argv[1], sys.argv[2]
sizes = [16, 24, 32, 48, 64, 128, 256]
images = []
with tempfile.TemporaryDirectory() as tmp:
    for size in sizes:
        png = os.path.join(tmp, f"{size}.png")
        if shutil.which("sips"):
            subprocess.run(["sips", "-s", "format", "png", "-z", str(size), str(size), source, "--out", png],
                           check=True, stdout=subprocess.DEVNULL, stderr=subprocess.DEVNULL)
        else:
            subprocess.run(["magick", source, "-resize", f"{size}x{size}", png], check=True)
        images.append((size, open(png, "rb").read()))
header = struct.pack("<HHH", 0, 1, len(images))
offset = 6 + 16 * len(images)
entries, data = b"", b""
for size, png in images:
    dim = 0 if size >= 256 else size
    entries += struct.pack("<BBBBHHII", dim, dim, 0, 0, 1, 32, len(png), offset + len(data))
    data += png
open(out, "wb").write(header + entries + data)
print(f"{out}: {len(images)} sizes")
