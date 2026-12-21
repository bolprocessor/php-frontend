# Bol Processor BP3: makes the syllables of spoken bols with the neural speech synthesiser Piper (https://github.com/rhasspy/piper)
#
# The script reads the bol phrases of a grammar (rules of subgrammars 5 and 6 of "-gr.dhati", written "dhatidhagena"...),
# adds their khali forms (dha -> ta, dhee -> tee, ge -> ke), has Piper speak each phrase written in Devanagari with a space
# between bols ("धा ति धा गे ना"), cuts it into syllables at the phoneme alignments given by Piper, and keeps for each syllable
# an occurrence from the middle of a phrase whose length is the median one. Each file starts LEAD seconds before its consonant.
# tr and kt are cut in two: tir_ti + ra (at the phoneme "ɾ") and ki + kit_t (at "ʈ").
#
# Requirements: Python 3.10 or later, ffmpeg, and in a virtual environment:  pip install numpy "piper-tts[alignment]"
# Voices: https://huggingface.co/rhasspy/piper-voices (each voice is a file NAME.onnx with NAME.onnx.json next to it; check its licence)
#
# Usage:  python make_syllables.py ../../ctests/-gr.dhati hi_IN-pratham-medium.onnx OUTFOLDER
# The folder gets one file NAME.wav per syllable (44100 Hz, mono, peak -2 dB) and "syllables.json", which tells where each one was taken.
# Piper's model has a random part, so each run gives slightly different syllables: listen to them, and run it again if one sounds wrong.
#
# To adapt it to other bols or another language, change DEV (spelling given to the voice), PARTS (bols cut in several syllables)
# and KHALI. The names of the syllables are those of the sound files read by "dhati.orc" and "Bols_pratham.json".
import sys, re, os, json, statistics, subprocess, wave, warnings
import numpy as np
warnings.filterwarnings("ignore")
from piper_tts import PiperVoice
DEV = {"dha": "धा", "ti": "ति", "ge": "गे", "na": "ना", "dhee": "धी", "tr": "तिर", "kt": "किट", "ta": "ता", "ke": "के", "tee": "ती"}
# syllables of each bol: name and the phoneme starting it (None = the bol's first phoneme)
PARTS = {"tr": [("tir_ti", None), ("ra", "ɾ")], "kt": [("ki", None), ("kit_t", "ʈ")]}
NAMES = sorted(DEV, key=len, reverse=True)
LEAD = 0.030
def split_bols(word):
    out, i = [], 0
    while i < len(word):
        for n in NAMES:
            if word.startswith(n, i): out.append(n); i += len(n); break
        else: return None
    return out
grammar, model, outdir = sys.argv[1:4]
os.makedirs(outdir, exist_ok=True)
phrases = []
for line in open(grammar, encoding="utf-8"):
    m = re.match(r"gram#[56]\s*\[\d+\].*?<->(.*)$", line)
    if not m: continue
    for w in re.findall(r"[a-z]+", m.group(1)):
        b = split_bols(w)
        if b and len(b) >= 3 and w not in phrases: phrases.append(w)
KHALI = {"dha": "ta", "dhee": "tee", "ge": "ke"}   # khali forms, as in the khali vibhag of the tala
for w in list(phrases):
    k = "".join(KHALI.get(b, b) for b in split_bols(w))
    if k not in phrases: phrases.append(k)
voice = PiperVoice.load(model, include_alignments=True); sr = voice.config.sample_rate
occ = {}
for w in phrases:
    bols = split_bols(w)
    chunks = list(voice.synthesize(" ".join(DEV[b] for b in bols), include_alignments=True))
    if len(chunks) != 1 or chunks[0].phoneme_alignments is None: print("skipped", w); continue
    x = chunks[0].audio_int16_array.astype(float); al = chunks[0].phoneme_alignments
    t, seq = 0, []
    for a in al: seq.append((t, a.phoneme)); t += a.num_samples
    groups, cur = [], []                       # phonemes of each bol, split at spaces
    for t, p in seq:
        if p in ("^", "$"): continue
        if p == " ":
            if cur: groups.append(cur); cur = []
        else: cur.append((t, p))
    if cur: groups.append(cur)
    if len(groups) != len(bols): print("skipped", w, len(groups), len(bols)); continue
    syl = []                                   # (name, start sample of its consonant)
    for b, g in zip(bols, groups):
        for name, ph in PARTS.get(b, [(b, None)]):
            st = g[0][0] if ph is None else next((t for t, p in g if p == ph), None)
            if st is None: break
            syl.append((name, st, b))
    if len(syl) != sum(len(PARTS.get(b, [1])) for b in bols): print("skipped", w, "parts"); continue
    end = len(x)
    while end > syl[-1][1] and abs(x[end - 1]) < 300: end -= 1
    for k, (name, st, b) in enumerate(syl):
        a = max(0, st - int(LEAD * sr)); e = syl[k + 1][1] - int(LEAD * sr) if k + 1 < len(syl) else end
        clip = x[a:e]
        if st - a < int(LEAD * sr): clip = np.concatenate([np.zeros(int(LEAD * sr) - (st - a)), clip])
        occ.setdefault(name, []).append({"phrase": w, "pos": k, "n": len(syl), "samples": clip,
            "prev": syl[k - 1][0] if k else "", "next": syl[k + 1][0] if k + 1 < len(syl) else ""})
chosen = {}
for s, L in occ.items():
    medial = [o for o in L if 0 < o["pos"] < o["n"] - 1] or L
    med = statistics.median(len(o["samples"]) for o in medial)
    chosen[s] = min(medial, key=lambda o: abs(len(o["samples"]) - med))
gain = 10 ** (-2 / 20) * 32767 / max(np.abs(o["samples"]).max() for o in chosen.values())
report = {}
for s, o in chosen.items():
    y = o["samples"] * gain; f = int(0.004 * sr); y[:f] *= np.linspace(0, 1, f); y[-f:] *= np.linspace(1, 0, f)
    tmp = os.path.join(outdir, "_tmp.wav"); w = wave.open(tmp, "wb"); w.setnchannels(1); w.setsampwidth(2); w.setframerate(sr)
    w.writeframes(np.clip(y, -32767, 32767).astype("<i2").tobytes()); w.close()
    subprocess.run(["ffmpeg", "-loglevel", "error", "-y", "-i", tmp, "-af", "aresample=44100", os.path.join(outdir, s + ".wav")], check=True); os.remove(tmp)
    report[s] = {"from": o["phrase"], "position": o["pos"] + 1, "of": o["n"], "between": [o["prev"], o["next"]],
                 "ms": round(1000 * len(o["samples"]) / sr), "occurrences": len(occ[s])}
json.dump({"voice": os.path.basename(model), "lead_ms": LEAD * 1000, "phrases": phrases, "syllables": report},
          open(os.path.join(outdir, "syllables.json"), "w"), indent=1, ensure_ascii=False)
print(len(phrases), "phrases")
for s, r in report.items(): print(s, r)
