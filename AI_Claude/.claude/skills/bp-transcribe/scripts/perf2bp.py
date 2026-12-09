"""Transcription of a human performance (MIDI) following its beats.
Part of the AI agent package (skill bp-transcribe), used by bptranscribe.py.

Each beat is moved to the nearest onset within 70 ms. Every G beats (default 2) make a
segment "_tempo(bpm/60) {G, ...}" whose metronome value is chosen so that the console
reaches the next segment where the performer does (the error is carried over: no drift).
Inside a segment, onsets are snapped to fractions of the beat (the nearest point of a
grid of up to 12 divisions when none fits within the tolerance). Notes starting within
35 ms and ending within 80 ms make a chord, each note keeping its velocity. Voices,
ties, the pedal line and bars are written by midi2bp.py.

Without beat dates (a MIDI file played on a keyboard), beats_from_onsets() finds them
from the onsets of the notes: tempo by autocorrelation, then dynamic programming
(the method of D. Ellis used by librosa).
"""
import math
import bisect
from fractions import Fraction as F

import midi2bp as m
from midiread import pedal_intervals, pedal_at

_snap = m.snap


def snap_always(t, T, tol, exact=False):
    """As midi2bp.snap(), else the nearest point of a grid of up to 12 divisions."""
    s = _snap(t, T, tol, exact)
    if s is not None:
        return s
    p = t / T
    best = None
    for b in (1, 2, 4, 3, 8, 6, 12, 5, 10):
        a = round(p * b)
        e = abs(p - a / b) * T + m.DCOST[b] * 1.5
        if best is None or e < best[0]:
            best = (e, F(a, b))
    return best[1], 9.0


def make_chords(notes, ton=35.0, toff=80.0):
    chords = []
    for on, off, ch, key, vel in notes:
        for c in chords:
            if c.ch == ch and abs(c.on - on) <= ton and abs(c.off - off) <= toff \
                    and key not in c.keys and min(abs(key - k) for k in c.keys) <= m.MAX_GAP:
                c.keys.append(key)
                c.vels.append(vel)
                break
        else:
            c = m.Chord(on, off, ch, [key], vel)
            c.vels = [vel]
            chords.append(c)
    for c in chords:
        order = sorted(range(len(c.keys)), key=lambda i: c.keys[i])
        c.keys = [c.keys[i] for i in order]
        c.vels = [c.vels[i] for i in order]
        c.vel = max(set(c.vels), key=c.vels.count)
    chords.sort(key=lambda c: (c.on, -c.keys[0]))
    return chords


def onset_envelope(notes, step=10.0):
    """Velocities of the onsets in steps of 10 ms, smoothed (Gaussian, 20 ms), divided
    by their standard deviation."""
    n = int((max(x[0] for x in notes) + 1000.0) / step) + 1
    raw = [0.0] * n
    for on, off, ch, key, vel in notes:
        raw[int(on / step)] += vel
    kernel = [math.exp(-0.5 * (i * step / 20.0) ** 2) for i in range(-6, 7)]
    ks = sum(kernel)
    kernel = [x / ks for x in kernel]
    env = [0.0] * n
    for i, v in enumerate(raw):
        if v:
            for j, w in enumerate(kernel):
                k = i + j - 6
                if 0 <= k < n:
                    env[k] += v * w
    mean = sum(env) / n
    sd = math.sqrt(sum((x - mean) ** 2 for x in env) / n) + 1e-9
    return [x / sd for x in env]


def candidate_beat_periods(notes, n=3, step=10.0):
    """The n best beat periods (ms) by autocorrelation of the onsets (pairs of onsets
    less than 1.2 s apart, Gaussian of 28 ms), weighted around 120 per minute, at
    least 15 % apart."""
    ons = sorted((x[0], x[4]) for x in notes)
    lags = list(range(int(300 / step), int(1200 / step) + 1))
    ac = [0.0] * len(lags)
    sigma = 28.0
    j0 = 0
    for i, (t, v) in enumerate(ons):
        for t2, v2 in ons[i + 1:]:
            d = t2 - t
            if d > 1200 + 3 * sigma:
                break
            if d < 300 - 3 * sigma:
                continue
            lo = max(0, int((d - 3 * sigma) / step) - lags[0])
            hi = min(len(lags) - 1, int((d + 3 * sigma) / step) - lags[0] + 1)
            for k in range(lo, hi + 1):
                ac[k] += v * v2 * math.exp(-0.5 * ((d - lags[k] * step) / sigma) ** 2)
    scored = []
    for k, l in enumerate(lags):
        prior = math.exp(-0.5 * (math.log2(l * step / 500.0) / 0.9) ** 2)
        scored.append((ac[k] * prior, l * step))
    out = []
    for _, P in sorted(scored, reverse=True):
        if all(abs(math.log(P / Q)) > math.log(1.15) for Q in out):
            out.append(float(P))
        if len(out) >= n:
            break
    return out


def beats_from_onsets(notes, period=None, step=10.0):
    """Beat dates (ms) from the onsets of notes [(on, off, ch, key, vel)], with a
    given beat period (ms) or the best one: dynamic programming, each beat following
    the previous one by about one period (the method of D. Ellis used by librosa)."""
    env = onset_envelope(notes, step)
    n = len(env)
    if period is None:
        period = candidate_beat_periods(notes, 1, step)[0]
    period = int(round(period / step))
    tight = 100.0
    dmin, dmax = max(1, period // 2), 2 * period
    pen = {d: -tight * math.log(d / period) ** 2 for d in range(dmin, dmax + 1)}
    score = list(env)
    back = [-1] * n
    for t in range(dmin, n):
        best, arg = 0.0, -1
        for d in range(dmin, min(dmax, t) + 1):
            c = score[t - d] + pen[d]
            if c > best:
                best, arg = c, t - d
        if arg >= 0:
            score[t] += best
            back[t] = arg
    start = max(0, n - period)
    t = max(range(start, n), key=lambda i: score[i])
    out = []
    while t >= 0:
        out.append(t * step)
        t = back[t]
    return sorted(out)


def segments(chords, beats_ms, t0, group=2):
    """Segments [(start ms, tempo, length in beats or None)] and the date where the
    console starts each one."""
    onsets = sorted(set(c.on for c in chords))
    bts = []
    for b in beats_ms:
        b -= t0
        near = min(onsets, key=lambda o: abs(o - b))
        b = near if abs(near - b) <= 70 else b
        if b >= -1 and (not bts or b > bts[-1] + 100):
            bts.append(max(0.0, b))
    if not bts or bts[0] > 1:
        bts.insert(0, 0.0)
    segs = []
    replays = []
    replay = 0.0
    starts = bts[::group]
    for k, s0 in enumerate(starts):
        replays.append(replay)
        if k + 1 < len(starts):
            bpm = max(20, round(60000.0 * group / max(50.0, starts[k + 1] - replay)))
            segs.append((s0, F(bpm, 60), F(group)))
            replay += group * 60000.0 / bpm
        else:
            ibi = (s0 - starts[k - 1]) / group if k else 600.0
            segs.append((s0, F(max(20, round(60000.0 / ibi)), 60), None))
    return segs, replays


def predicted_fit(notes, beats_ms, group=2, tol=25.0):
    """Share of onsets that the console should play within 30 ms of the performance
    (their segment's start in the replay plus their snapped position), without running it."""
    t0 = min(n[0] for n in notes)
    chords = make_chords([(on - t0, off - t0, ch, k, v) for on, off, ch, k, v in notes])
    segs, replays = segments(chords, beats_ms, t0, group)
    starts = [s[0] for s in segs]
    ok = 0
    k = 0
    for c in chords:
        while k + 1 < len(starts) and c.on >= starts[k + 1] - tol:
            k += 1
        T = 1000.0 / float(segs[k][1])
        P = snap_always(c.on - starts[k], T, tol)[0]
        if abs(replays[k] + float(P) * T - c.on) <= 30:
            ok += 1
    return 100.0 * ok / len(chords)


def free_ends(notes, sw, chord_tol=35.0, min_dur=40.0):
    """Notes released while the sustain pedal is held: their NoteOff is not heard, the
    sound lasting until the pedal is released. Each such note is made to end at the next
    onset of its channel (not one of its own chord), or at the release of the pedal if no
    note starts before, as long as the pedal is held from that date to its NoteOff: the
    sound is the same, and notes following each other become lines and chords whose runs
    are written {1, A B C D}."""
    iv = pedal_intervals(sw)
    ons = {}
    for n in notes:
        ons.setdefault(n[2], []).append(n[0])
    for ch in ons:
        ons[ch].sort()
    out = []
    for on, off, ch, key, vel in notes:
        p = pedal_at(iv.get(ch, []), off)
        if p is None:
            out.append((on, off, ch, key, vel))
            continue
        a, b = p
        lo = max(a, on + min_dur)
        lst = ons[ch]
        i = bisect.bisect_right(lst, max(lo, on + chord_tol) - 1e-6)
        new = lst[i] if i < len(lst) and lst[i] <= b else b
        if new == float('inf') or new < lo:
            new = off
        out.append((on, new, ch, key, vel))
    return out


GRIDS = (1, 2, 3, 4, 5, 6, 8, 12)  # 5 since 2026-12-04 (quintuplets)
FIVE_COST = 1.0      # added to the cost of a division by 5
FIVE_MAXERR = 45.0   # largest move of an onset onto a division by 5 (ms)


def regular_onsets(notes, segs, maxerr=45.0, sigma=15.0, weight=2.0, chord_tol=35.0):
    """Onsets moved onto a regular division of their beat: for each beat of each segment,
    the division n (GRIDS, steps of at least 40 ms) whose points are the nearest to its
    onsets, simple divisions preferred, no two onsets more than chord_tol apart on the
    same point, none moved by more than maxerr ms. A run played evenly then has equal
    durations, written {1, A B C D}. Beats that no division fits keep their onsets."""
    starts = [s[0] for s in segs]
    by_beat = {}
    for i, n in enumerate(notes):
        k = max(0, bisect.bisect_right(starts, n[0] + 1e-6) - 1)
        T = 1000.0 / float(segs[k][1])
        p = (n[0] - starts[k]) / T
        j = int(math.floor(p + 1e-9))
        by_beat.setdefault((k, j), []).append((i, p))
    on = [n[0] for n in notes]
    for (k, j), items in by_beat.items():
        T = 1000.0 / float(segs[k][1])
        best = None
        for g in GRIDS:
            if T / g < 40.0:
                continue
            # divisions by 3 and 5 cost a little more than the binary ones of the same size
            cost = weight * math.log2(g) + (1.0 if g % 3 == 0 else FIVE_COST if g % 5 == 0 else 0.0)
            lim = min(maxerr, FIVE_MAXERR) if g % 5 == 0 else maxerr
            pts = {}
            ok = True
            for i, p in items:
                q = round(p * g) / g
                e = abs(p - q) * T
                if e > lim:
                    ok = False
                    break
                cost += (e / sigma) ** 2
                others = pts.setdefault(q, [])
                if any(abs(p - o) * T > chord_tol for o in others):
                    ok = False
                    break
                others.append(p)
            if ok and (best is None or cost < best[0]):
                best = (cost, g)
        if best is None:
            continue
        g = best[1]
        for i, p in items:
            on[i] = starts[k] + round(p * g) / g * T
    out = [[on[i], max(n[1], on[i] + 10.0), n[2], n[3], n[4]] for i, n in enumerate(notes)]
    # a note moved earlier must not start before the end of the previous note of its key:
    # the console would miss the tie of that note across a segment
    keys = {}
    for x in out:
        keys.setdefault((x[2], x[3]), []).append(x)
    for xs in keys.values():
        xs.sort(key=lambda x: x[0])
        for a, b in zip(xs, xs[1:]):
            if a[1] > b[0]:
                a[1] = max(a[0] + 10.0, b[0])
    return [tuple(x) for x in out]


def transcribe_performance(notes, sw, beats_ms, group=2, tol=25.0, free=0, vtol=0, regular=0):
    """Score text, or None. notes and sw as midiread.load() gives them (ms);
    beats_ms: beat dates in ms on the same time scale. free: notes released under the
    sustain pedal end at the next onset (free_ends()); vtol: velocities averaged over
    groups of notes of a field within +/- vtol (midi2bp.VEL_TOL)."""
    t0 = min(n[0] for n in notes)
    notes = [(on - t0, off - t0, ch, k, v) for on, off, ch, k, v in notes]
    sw = [(t - t0, ch, ctl, on) for t, ch, ctl, on in sw]
    chords = make_chords(notes)
    segs, _ = segments(chords, beats_ms, t0, group)
    if regular or free:
        if regular:
            # 1: onsets kept within 45 ms; 2: within 60 ms, simpler divisions preferred
            notes = regular_onsets(notes, segs, *((45.0, 15.0, 2.0) if regular < 2 else (60.0, 25.0, 4.0)))
        if free:
            notes = free_ends(notes, sw)
        chords = make_chords(notes)
    sw = sw + m.control_events()
    m.attach_controls(chords)
    # a coarser grid than for scores: durations close to the quantization (e.g. 1/48 of a
    # beat, 24 ms) made the console shift the following notes of their field
    saved = m.DENS, m.MIN_STEP, m.VEL_TOL, m.EXACT_ONSETS
    m.DENS, m.MIN_STEP = [b for b in m.DENS if b <= 12], 40.0
    m.VEL_TOL = vtol
    m.EXACT_ONSETS = bool(regular)
    m.TOP_VEL[0] = 64
    m.snap = snap_always
    try:
        return m.write_segments(chords, sw, segs, tol)
    finally:
        m.snap = _snap
        m.DENS, m.MIN_STEP, m.VEL_TOL, m.EXACT_ONSETS = saved
