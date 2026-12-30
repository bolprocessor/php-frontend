"""Transcribe a MIDI file to Bol Processor polymetric notation.

Usage: python3 midi2bp.py FILE.mid [--tol MS] [--debug]

Steps:
 1. notes (onset, offset, channel, key, velocity) and switches (pedal...);
 2. chords: notes of a channel starting and ending together with the same velocity;
 3. beat: candidate periods T (best of each band of 4 %) for which every onset is
    a simple fraction of the beat within the tolerance; the tempo is the simplest
    fraction close to 1000/T (metronome 60);
 4. voices: chords placed in monophonic voices (contiguous first, then closest
    pitch), overlaps read as _legato(20);
 5. each voice written as a field of {D, field1, field2...}, runs of equal
    durations grouped as {total, a b c}, with _vel(), _legato(), _chan(),
    _switchon()/_switchoff() where they change, and the controllers of controls.py
    (set by use_controls(): values before the notes, changes between onsets and
    scripts in the field of the switches);
 6. among the candidate periods, the shortest text is kept.
"""
import sys
import os
import math
from fractions import Fraction as F
from collections import defaultdict

try:  # numpy makes the search for the beat faster; plain Python is used without it
    import numpy as np
except ImportError:
    np = None

sys.path.insert(0, os.path.dirname(os.path.abspath(__file__)))
from midiread import load  # noqa: E402
from controls import tools_before  # noqa: E402

NAMES = ['C', 'C#', 'D', 'D#', 'E', 'F', 'F#', 'G', 'G#', 'A', 'A#', 'B']
DENS = [1, 2, 4, 3, 8, 6, 16, 12, 5, 10, 24, 20, 32]
DCOST = {b: math.log2(b) + (0 if b in (1, 2, 4, 8, 16, 32) else 1.0 if b in (3, 6, 12, 24) else 2.5)
         for b in DENS}
LEGATOS = [0, 20]
MIN_STEP = 15.0  # ms: no grid finer than this
MAX_RESID = 15.0  # ms: onsets farther than this from their position make a poor fit
MAX_GAP = 12  # semitones: wider gaps split a chord (one hand each)
VEL_TOL = 0  # > 0: velocities averaged over groups of notes of a voice (smooth_velocities())
TOP_VEL = [64]  # with VEL_TOL: velocity written before the last expression, which its fields inherit
EXACT_ONSETS = False  # True: write() keeps the division on which an onset falls exactly (snap())


class Unfit(Exception):
    pass


CTL = None  # controls.Timeline of the file being transcribed, times from its first note


def use_controls(timeline):
    global CTL
    CTL = timeline


def attach_controls(chords):
    """Values of the controllers of its channel at the onset of each chord (times from the
    first note), written before it by write_field()."""
    for c in chords:
        c.cst = CTL.state_at(c.ch, c.on) if CTL is not None and CTL.kinds else None


def control_events():
    """Controls carried with the switches: (t, ch, 'tool', (script, values)), written in the
    field of the switches (see controls.py)."""
    return CTL.between() if CTL is not None else []


def note_name(k):
    # keys 0 to 11 are C00 to B00 in the console (2026-12-30: written C-1 to B-1, they were lost)
    return NAMES[k % 12] + (str(k // 12 - 1) if k >= 12 else '00')


def frac(x):
    x = F(x)
    return str(x.numerator) if x.denominator == 1 else '%d/%d' % (x.numerator, x.denominator)


# ---------------------------------------------------------------- grid

def snap(t, T, tol, exact=False):
    """Simplest fraction a/b of the beat T within the tolerance of t ms:
    (Fraction, cost) or None. The tolerance is at most 27 % of the grid step.
    With exact (onsets in write()), a division on which t falls exactly (0.5 ms) comes
    first, so that onsets placed on a division (regular_onsets() of perf2bp.py,
    quintuplets) keep it: 2/5 of a beat was written 5/12, its first fit within the tolerance."""
    p = t / T
    for b in DENS if exact else ():
        if T / b >= MIN_STEP and abs(p * b - round(p * b)) * T / b <= 0.5:
            return F(round(p * b), b), DCOST[b]
    for b in DENS:
        step = T / b
        if step < MIN_STEP:
            continue
        a = round(p * b)
        if abs(p - a / b) * T <= min(tol, 0.27 * step):
            return F(a, b), DCOST[b]
    return None


def snap_any(t, T):
    """Nearest grid point, whatever the error (used for offsets only)."""
    p = t / T
    best = None
    for b in DENS:
        if T / b < MIN_STEP:
            continue
        a = round(p * b)
        e = abs(p - a / b) * T + DCOST[b] * 2
        if best is None or e < best[0]:
            best = (e, F(a, b))
    return best[1]


def snap_control(t, T):
    """Nearest point of a grid of the beat for a controller, whatever its simplicity: dense
    changes (e.g. pitch bend every 20 ms) would otherwise fall on the same point. Steps of at
    least 10 ms (the quantization), divisions of DENS only: finer ones (1/64...) raised the
    resolution of the bar and made the console's dates of the notes drift."""
    p = t / T
    best = None
    for b in sorted(DENS):
        if T / b < 10.0:
            continue
        a = round(p * b)
        e = abs(p - a / b) * T
        if best is None or e < best[0] - 0.5:
            best = (e, F(a, b))
    return best[1]


def snap_boundary(t, T):
    """Length of a segment: the simplest fraction within 4 ms, else the nearest."""
    p = t / T
    best = None
    for b in DENS:
        if T / b < MIN_STEP:
            continue
        a = round(p * b)
        e = abs(p - a / b) * T
        if e <= 4.0:
            return F(a, b)
    # an exact length (within 1 ms), even if less simple
    for q in range(2, 2000):
        a = round(p * q)
        if abs(p - a / q) * T <= 1.0:
            return F(a, q)
    return F(p).limit_denominator(10000)


PERIODS = None


def periods(tmin=250.0, tmax=1500.0):
    global PERIODS
    if PERIODS is None:
        n = int(math.log(tmax / tmin) / math.log(1.0015)) + 1
        PERIODS = [tmin * 1.0015 ** i for i in range(n)]
        if np is not None:
            PERIODS = np.array(PERIODS)
    return PERIODS


def period_totals(times, tol, limit=None):
    """Total cost of the onsets for each period of periods() (inf if one fits no
    grid; with limit, inf also when the total exceeds it)."""
    if np is not None:
        tot = cost_matrix(times, tol).sum(axis=1)
        return list(tot) if limit is None else [x if x <= limit else float('inf') for x in tot]
    out = []
    inf = float('inf')
    for T in periods():
        grid = [(b, T / b, min(tol, 0.27 * T / b), DCOST[b]) for b in DENS if T / b >= MIN_STEP]
        total = 0.0
        for t in times:
            p = t / T
            for b, step, e, cost in grid:
                if abs(p * b - round(p * b)) * step <= e:
                    total += cost
                    break
            else:
                total = inf
                break
            if limit is not None and total > limit:
                total = inf
                break
        out.append(total)
    return out


def cost_matrix(times, tol):
    """Cost of each onset (columns) for each period (rows); inf if it fits no grid."""
    Ts = periods()[:, None]
    p = np.asarray(times, dtype=float)[None, :] / Ts
    cost = np.full(p.shape, np.inf)
    free = np.ones(p.shape, dtype=bool)
    for b in DENS:
        step = Ts / b
        err = np.abs(p * b - np.round(p * b)) / b * Ts
        ok = free & (err <= np.minimum(tol, 0.27 * step)) & (step >= MIN_STEP)
        cost[ok] = DCOST[b]
        free &= ~ok
    return cost


def candidate_periods(times, tol):
    span = max(times) if times else 1000.0
    Ts = periods()
    tot = period_totals(times, tol)
    bands = {}
    for i, x in enumerate(tot):
        if x == float('inf'):
            continue
        T = float(Ts[i])
        sc = float(x) + 0.35 * span / T
        b = int(math.log(T) / math.log(1.04))
        if b not in bands or sc < bands[b][0]:
            bands[b] = (sc, T)
    return sorted(bands.values())


def simplest_between(lo, hi, depth=0):
    """Fraction with the smallest denominator in [lo, hi], 0 < lo <= hi
    (continued fractions)."""
    a = math.floor(lo)
    if depth > 12:  # interval too narrow: a near fraction rather than a huge one
        return F((lo + hi) / 2).limit_denominator(1000)
    if a == lo:
        return F(a) if a > 0 else F(lo).limit_denominator(1000)
    if a + 1 <= hi:
        return F(a + 1)
    x = a + 1 / simplest_between(1 / (hi - a), 1 / (lo - a), depth + 1)
    return x if x.denominator <= 1000 else F((lo + hi) / 2).limit_denominator(1000)


def refine(times, T, tol, quant=10.0):
    """Beat period consistent with every onset within the quantization (10 ms),
    then the simplest tempo fraction in that range. Falls back on least squares."""
    for _ in range(3):
        num = den = 0.0
        for t in times:
            s = snap(t, T, tol)
            if s is None or s[0] == 0:
                continue
            num += t * float(s[0])
            den += float(s[0]) ** 2
        if den:
            T = num / den
    for e in (quant, 1.5 * quant):
        lo, hi = 0.0, 1e9
        for t in times:
            s = snap(t, T, tol)
            if s is None or s[0] == 0:
                continue
            p = float(s[0])
            lo = max(lo, (t - e) / p)
            hi = min(hi, (t + e) / p)
        if 0 < lo <= hi:
            r = simplest_between(1000.0 / hi, 1000.0 / lo)
            return r, 1000.0 / float(r)
    r = 1000.0 / T
    best = None
    for q in range(1, 128):
        p = round(r * q)
        if p > 0 and abs(p / q / r - 1) < 0.003:
            best = F(p, q)
            break
    if best is None:
        best = F(r).limit_denominator(1000)
    return best, 1000.0 / float(best)


# ---------------------------------------------------------------- structures

class Chord:
    def __init__(self, on, off, ch, keys, vel):
        self.on, self.off, self.ch, self.keys, self.vel = on, off, ch, keys, vel
        self.P = None
        self.slot = None
        self.legato = None
        self.tie_in = self.tie_out = False

    def copy(self, on, off):
        c = Chord(on, off, self.ch, self.keys, self.vel)
        c.tie_in, c.tie_out = self.tie_in, self.tie_out
        if hasattr(self, 'vels'):
            c.vels = self.vels
        c.cst = getattr(self, 'cst', None)
        if hasattr(self, 'raw'):
            c.raw = self.raw
        return c

    def pitch(self):
        return sum(self.keys) / len(self.keys)


def make_chords(notes, tol):
    chords = []
    for on, off, ch, key, vel in notes:
        for c in chords:
            if c.ch == ch and c.vel == vel and abs(c.on - on) <= tol and abs(c.off - off) <= tol \
                    and key not in c.keys and min(abs(key - k) for k in c.keys) <= MAX_GAP:
                c.keys.append(key)
                break
        else:
            chords.append(Chord(on, off, ch, [key], vel))
    for c in chords:
        c.keys.sort()
    chords.sort(key=lambda c: (c.on, -c.keys[0]))
    return chords


def residual(times, T, tol):
    """Largest distance (ms) between an onset and its grid position."""
    r = 0.0
    for t in times:
        x = snap(t, T, tol)
        if x is None:
            return float('inf')
        r = max(r, abs(t - float(x[0]) * T))
    return r


def best_text(chords, sw, tol, dur_ms=None, final=True, debug=False, want_beat=False):
    """(text, residual): among the candidate beats, those leaving every onset within
    MAX_RESID of its position first, then the shortest text. Times are relative to
    the start; dur_ms is the duration of a segment followed by another one."""
    times = sorted(set(round(c.on, 1) for c in chords if not c.tie_in))
    if dur_ms is not None:
        times.append(dur_ms)
    best = None
    for sc, T in candidate_periods(times, tol):
        r, T2 = refine(times, T, tol)
        res = residual(times, T2, tol)
        try:
            D = None
            if dur_ms is not None:
                s = snap(dur_ms, T2, tol)
                D = s[0] if s else snap_any(dur_ms, T2)
            text = write(chords, sw, r, T2, tol, D, final)
        except Unfit as e:
            if debug:
                print('# T=%.1f tempo=%s score=%.1f unfit: %s' % (T, r, sc, e), file=sys.stderr)
            continue
        if debug:
            print('# T=%.1f tempo=%s score=%.1f resid=%.1f len=%d' % (T, r, sc, res, len(text)), file=sys.stderr)
        key = (res > MAX_RESID, len(text))
        if best is None or key < best[0]:
            best = (key, text, res, r, T2)
    if best is None:
        return None, float('inf')
    if want_beat:
        return best[1], best[2], best[3], best[4]
    return best[1], best[2]


def fits(times, tol, maxmean=1.5):
    """Is there a beat for which these onsets are simple fractions?"""
    if len(times) <= 2:
        return True
    lim = maxmean * len(times)
    return any(x <= lim for x in period_totals(times, tol, lim))


def segment_starts(times, tol):
    """Greedy segmentation of the onsets in parts of constant tempo."""
    starts = []
    s = 0
    n = len(times)
    while s < n:
        rel = lambda e: [t - times[s] for t in times[s:e + 1]]  # noqa: E731
        if fits(rel(n - 1), tol):
            e = n - 1
        else:
            lo, hi = s + 1, n - 1  # fits(lo), not fits(hi)
            while hi - lo > 1:
                mid = (lo + hi) // 2
                if fits(rel(mid), tol):
                    lo = mid
                else:
                    hi = mid
            e = lo
        starts.append(times[s])
        s = e + 1
    return starts


def split_at(chords, sw, bounds, tol):
    """Chords and switches of each part between boundaries (ms), times relative to
    its start; notes crossing a boundary are tied. cross(c, b) says whether chord c
    goes on after boundary b."""
    parts = []
    pending = []
    for k, s0 in enumerate(bounds):
        s1 = bounds[k + 1] if k + 1 < len(bounds) else None
        local = []
        carry = []
        # a chord starting just before a boundary (within the tolerance) is on it
        for c in pending + [c for c in chords if (k == 0 or c.on >= s0 - tol)
                            and (s1 is None or c.on < s1 - tol)]:
            if s1 is not None and getattr(c, 'cross_end', c.off) > s1 + tol:
                a = c.copy(c.on - s0, s1 - s0)
                a.tie_out = True
                local.append(a)
                b = c.copy(s1, c.off)
                b.tie_in = True
                b.tie_out = c.tie_out
                b.cross_end = getattr(c, 'cross_end', c.off)
                carry.append(b)
            else:
                local.append(c.copy(c.on - s0, c.off - s0))
        pending = carry
        local.sort(key=lambda c: (c.on, -c.keys[0]))
        lsw = [(t - s0, ch, ctl, on) for t, ch, ctl, on in sw
               if (t >= s0 - tol or k == 0) and (s1 is None or t < s1 - tol)]
        parts.append((local, lsw, None if s1 is None else s1 - s0))
    return parts


def write_bars(chords, sw, tempo, T, tol, debug=False, D=None, final=True):
    """The same transcription cut in bars of L beats (1.2 to 5 s), L crossing
    the fewest notes, then starting most bars on an onset."""
    top = TOP_VEL[0]
    try:
        write(chords, sw, tempo, T, tol, D, final)  # sets P and slot of every chord
    except Unfit:
        return None
    finally:
        TOP_VEL[0] = top  # this text is not kept
    end = D if D is not None else max(c.P + c.slot for c in chords)
    best = None
    for L in range(1, 33):
        if not 600 <= L * T <= 5000 or L >= end:
            continue
        nb = int(math.ceil(end / L))
        cross = sum(1 for c in chords for k in range(1, nb) if c.P < k * L < c.P + c.slot)
        starts = sum(1 for k in range(nb) if any(c.P == k * L for c in chords))
        key = (cross, -starts / nb, (end / L).denominator != 1, L not in (2, 3, 4, 6, 8, 12),
               abs(L * T - 2000))
        if best is None or key < best[0]:
            best = (key, L)
    if best is None:
        return None
    L = best[1]
    if debug:
        print('# bars of %d beats, key %s' % (L, best[0]), file=sys.stderr)
    # onsets moved to their grid date; crossing decided on slots, not on sounding
    # ends (legato)
    grid = []
    for c in chords:
        g = c.copy(float(c.P) * T, c.off)
        g.cross_end = float(c.P + c.slot) * T
        grid.append(g)
    nb = int(math.ceil(end / L))
    bounds = [k * L * T for k in range(nb)]
    texts = []
    for k, (local, lsw, dur) in enumerate(split_at(grid, sw, bounds, tol)):
        last = dur is None
        Dk = F(L) if not last else (end - (nb - 1) * L if D is not None else None)
        if not local and not lsw:
            if Dk is not None:
                texts.append('{%s, -}' % frac(Dk) if k else '_tempo(%s) {%s, -}' % (frac(tempo), frac(Dk)))
            continue
        try:
            t = write(local, lsw, tempo, T, tol, Dk, final if last else False)
        except Unfit as e:
            if debug:
                print('# bar %d: %s' % (k + 1, e), file=sys.stderr)
            TOP_VEL[0] = top
            return None
        texts.append(t if k == 0 else t[t.index(' ') + 1:])  # tempo only before the first bar
    return ' '.join(x for x in texts if x)


def fit_flags(rel, T, tol, maxden=12):
    """For onsets rel (ms from a segment start, numpy): does each fall on a simple
    fraction of the beat T (denominator at most maxden)? Also the cost of each."""
    grid = [(b, T / b, min(tol, 0.27 * T / b), DCOST[b]) for b in DENS if b <= maxden and T / b >= MIN_STEP]
    if np is None:
        ok, cost = [], []
        for t in rel:
            p = t / T
            for b, step, e, c in grid:
                if abs(p * b - round(p * b)) * step <= e:
                    ok.append(True)
                    cost.append(c)
                    break
            else:
                ok.append(False)
                cost.append(0.0)
        return ok, cost
    p = np.asarray(rel, dtype=float) / T
    ok = np.zeros(len(p), dtype=bool)
    cost = np.zeros(len(p))
    for b, step, e, c in grid:
        err = np.abs(p * b - np.round(p * b)) * step
        new = ~ok & (err <= e)
        cost[new] = c
        ok |= new
    return ok, cost


def tempo_set(chords, starts, tol, debug=False, maxden=60):
    """Simple tempos found in the segments, with their simple multiples."""
    found = set()
    for k, s0 in enumerate(starts):
        s1 = starts[k + 1] if k + 1 < len(starts) else float('inf')
        times = sorted(set(round(c.on - s0, 1) for c in chords if s0 <= c.on < s1))
        if len(times) < 8:
            continue
        cands = candidate_periods(times, tol)
        if not cands:
            continue
        for _, T in cands[:3]:
            r, T2 = refine(times, T, tol)
            if r.denominator <= maxden and residual(times, T2, tol) <= 10.0:
                found.add(r)
                break
    out = set()
    for x in found:
        for m in (F(1, 2), F(1), F(2)):
            y = x * m
            if 250 <= 1000 / float(y) <= 1500:
                out.add(y)
    if debug:
        print('# tempos found', sorted(found), file=sys.stderr)
    return sorted(out, key=lambda y: (y.denominator, y))


def reach_of(rel, T, tol):
    """Number of consecutive onsets (ms from the segment start) on simple fractions
    of beat T, and their cost."""
    ok, cost = fit_flags(rel, T, tol)
    # up to the first onset that fits no grid, or where the mean cost of the last 12
    # exceeds 2.5 (the mean of all of them for the first 11)
    total = 0.0
    window = []
    for i, (o, c) in enumerate(zip(ok, cost)):
        if not o:
            return i, total
        window.append(c)
        if len(window) > 12:
            window.pop(0)
        if sum(window) / len(window) > 2.5:
            return i, total
        total += c
    return len(ok), total


def segment_by_tempos(chords, tempos, tol):
    """Segments of fixed tempos [(start ms, tempo, length in beats or None)].
    From each start, the tempo under which most consecutive onsets fall on simple
    fractions; the next segment starts on a grid point (1/4 beat) of this one
    between its last fitting onset and the next onset, the point and the tempo
    being chosen together for the longest reach."""
    times = sorted(set(round(c.on, 1) for c in chords))
    n = len(times)

    def best_from(b, s):
        best = None
        rel = [t - b for t in times[s:]]
        for r in tempos:
            reach, cost = reach_of(rel, 1000.0 / float(r), tol)
            key = (-reach, cost)
            if best is None or key < best[0]:
                best = (key, r, reach)
        return best

    segs = []
    b, s = float(times[0]), 0
    first = best_from(b, s)
    r, reach = first[1], max(1, first[2])
    while True:
        e = s + reach  # first onset not in this segment
        if e >= n:
            segs.append((b, r, None))
            return segs
        T = 1000.0 / float(r)
        # the next segment starts exactly on its first onset: a boundary on a grid
        # point before it would shift the whole segment by that difference
        D = snap_boundary(float(times[e]) - b, T)
        segs.append((b, r, D))
        b = b + float(D) * T
        got = best_from(b, e)
        s, r, reach = e, got[1], max(1, got[2])


def segmentation_cost(chords, segs):
    """Total cost of the onset positions in their segments, plus 5 per segment."""
    times = sorted(set(round(c.on, 1) for c in chords))
    total = 5.0 * len(segs)
    for k, (b, r, D) in enumerate(segs):
        b1 = segs[k + 1][0] if k + 1 < len(segs) else 1e12
        rel = [t - b for t in times if b - 12 <= t < b1 - 12]
        ok, cost = fit_flags(rel, 1000.0 / float(r), 12.0, maxden=32)
        total += sum(c if o else 20.0 for o, c in zip(ok, cost))
    return total


def write_segments(chords, sw, segs, tol, debug=False):
    """Text of segments of fixed tempos, notes tied across."""
    bounds = [t for t, _, _ in segs]
    texts = []
    parts = split_at(chords, sw, bounds, tol)
    for k, ((local, lsw, dur), (_, r, D)) in enumerate(zip(parts, segs)):
        T = 1000.0 / float(r)
        if not local:
            if D is not None:
                texts.append('_tempo(%s) {%s, -}' % (frac(r), frac(D)))
            continue
        try:
            barred = write_bars(local, lsw, r, T, tol, debug, D, D is None)
            texts.append(barred if barred is not None else write(local, lsw, r, T, tol, D, D is None))
        except Unfit as e:
            if debug:
                print('# segment %d (%s): %s' % (k, r, e), file=sys.stderr)
            return None
    return ' '.join(texts)


def transcribe(path, tol=40.0, debug=False):
    notes, sw = load(path)
    if not notes:
        return ''
    t0 = min(n[0] for n in notes)
    notes = [(on - t0, off - t0, ch, k, v) for on, off, ch, k, v in notes]
    sw = [(t - t0, ch, ctl, on) for t, ch, ctl, on in sw] + control_events()
    chords = make_chords(notes, 15.0)
    attach_controls(chords)
    got = best_text(chords, sw, tol, debug=debug, want_beat=True)
    single, sres = got[0], got[1]
    if single is not None and sres <= MAX_RESID and max(c.on for c in chords) < 60000:
        # a short input (sample) that one tempo fits: no segmentation. Over a whole piece,
        # one tempo with fine fractions may fit every onset by chance.
        barred = write_bars(chords, sw, got[2], got[3], tol, debug)
        if barred is not None and len(barred) <= 1.6 * len(single):
            return barred
        return single
    if single is not None:
        barred = write_bars(chords, sw, got[2], got[3], tol, debug)
        if barred is not None and len(barred) <= 1.6 * len(single):
            single = barred
    times = sorted(set(round(c.on, 1) for c in chords))
    starts = segment_starts(times, 12.0)
    if debug:
        print('# segments at', [round(x) for x in starts], file=sys.stderr)
    if len(starts) == 1:
        return single
    # two sets of tempos: simple ones (denominator up to 15) and finer ones (up to
    # 60, for expressive tempo maps); the segmentation whose onsets fall on the
    # simplest fractions is kept
    options = []
    for maxden in (15, 60):
        tempos = tempo_set(chords, starts, 12.0, debug, maxden)
        if not tempos:
            continue
        segs = segment_by_tempos(chords, tempos, 12.0)
        c = segmentation_cost(chords, segs)
        if debug:
            print('# tempos up to /%d: %d segments, cost %.0f' % (maxden, len(segs), c), file=sys.stderr)
        options.append((c, maxden, segs))
    for c, maxden, segs in sorted(options, key=lambda x: x[0]):
        fixed = write_segments(chords, sw, segs, tol, debug)
        if fixed is not None:
            return fixed
    parts = []
    worst = 0.0
    pending = []  # continuations of tied chords
    for k, s0 in enumerate(starts):
        s1 = starts[k + 1] if k + 1 < len(starts) else None
        local = []
        carry = []
        for c in pending + [c for c in chords if c.on >= s0 and (s1 is None or c.on < s1 - 0.5)]:
            if s1 is not None and c.off > s1 + tol:
                a = c.copy(c.on - s0, s1 - s0)
                a.tie_out = True
                local.append(a)
                b = c.copy(s1, c.off)
                b.tie_in = True
                b.tie_out = c.tie_out
                carry.append(b)
            else:
                local.append(c.copy(c.on - s0, c.off - s0))
        pending = carry
        local.sort(key=lambda c: (c.on, -c.keys[0]))
        lsw = [(t - s0, ch, ctl, on) for t, ch, ctl, on in sw
               if t >= s0 - tol and (s1 is None or t < s1 - tol) or (k == 0 and t < s0)]
        text, res = best_text(local, lsw, tol, None if s1 is None else s1 - s0, s1 is None, debug)
        if text is None:
            if debug:
                print('# segment %d: no text' % k, file=sys.stderr)
            return single
        parts.append(text)
        worst = max(worst, res)
    seg = ' '.join(parts)
    if debug:
        print('# single resid %.1f len %d; segmented worst %.1f len %d: %s' % (
            sres, len(single or ''), worst, len(seg), seg), file=sys.stderr)
    if single is None or (worst <= MAX_RESID and (sres > MAX_RESID or len(seg) < len(single))) \
            or (sres > MAX_RESID and worst < sres):
        return seg
    return single


def end_position(c, T, tol):
    """Position of the end of a note: its offset on the grid, else its duration
    as a simple fraction, else the nearest grid point after its onset."""
    s = snap(c.off, T, tol)
    if s and s[0] > c.P:
        return s[0]
    s = snap(c.off - c.on, T, tol)
    if s and s[0] > 0:
        return c.P + s[0]
    q = snap_any(c.off, T)
    if q > c.P:
        return q
    return c.P + snap_any(max(c.off - c.on, MIN_STEP), T) or c.P + F(1, 16)


def assign_voices(chords, T, tol):
    voices = defaultdict(list)
    for c in chords:
        vl = voices[c.ch]
        best = None
        for v in vl:
            last = v[-1]
            if last.P >= c.P:
                continue
            exp0 = float(c.P - last.P) * T
            dur = last.off - last.on
            if dur <= exp0 + tol:
                kind = 0
            elif abs(dur - exp0 * 1.2) <= tol + 0.05 * exp0:
                kind = 1
            else:
                continue
            contiguous = abs(min(last.off, last.on + exp0) - c.on) <= tol
            score = (kind, abs(c.pitch() - last.pitch()) + (0 if contiguous else 7))
            if best is None or score < best[0]:
                best = (score, v)
        if best is None:
            vl.append([c])
        else:
            best[1].append(c)
    return voices


def write(chords, sw, tempo, T, tol, D=None, final=True):
    for c in chords:
        s = snap(c.on, T, tol, EXACT_ONSETS)
        if s is None:
            raise Unfit('onset %d' % c.on)
        c.P = s[0]
        if D is not None and c.P >= D and c.on < float(D) * T:
            c.P = D - F(1, 12)  # an onset just before the end, snapped onto it
    starts = defaultdict(list)
    for c in chords:
        for k in c.keys:
            starts[(c.ch, k)].append(c.on)

    def cut_by_same_key(c):
        # the end is unknown only if every key of the chord starts again at its end
        return all(any(c.on + 1 < o and abs(o - c.off) <= 3 for o in starts[(c.ch, k)]) for k in c.keys)

    voices = assign_voices(chords, T, tol)
    end = F(0)
    for vl in voices.values():
        for v in vl:
            for i, c in enumerate(v):
                if c.tie_out:
                    if D is None or c.P >= D:
                        raise Unfit('tie')
                    c.slot, c.legato = D - c.P, None
                    continue
                dur = c.off - c.on
                nxt = v[i + 1].P if i + 1 < len(v) else None
                # A note ended by the next strike of its key really ends there: if
                # written longer, the console would hold the key until its end,
                # since it delays the NoteOff of a key while another instance sounds
                # (https://bolprocessor.org/control-noteon-noteoff/).
                cut = False
                if nxt is not None:
                    gap = float(nxt - c.P) * T
                    if dur < gap - tol and not cut:
                        q = end_position(c, T, tol)
                        if q >= nxt:
                            c.slot = nxt - c.P
                        else:
                            c.slot = q - c.P
                        c.legato = 0
                    else:
                        c.slot = nxt - c.P
                        c.legato = None if cut else min(LEGATOS, key=lambda L: abs(dur - gap * (1 + L / 100)))
                else:
                    c.slot = None
                    for L in ([None] if cut else LEGATOS):
                        e = c.on + dur / (1 + (L or 0) / 100)
                        s = snap(e, T, tol)
                        if s and s[0] > c.P:
                            c.slot, c.legato = s[0] - c.P, L
                            break
                    if c.slot is None:
                        c.slot, c.legato = end_position(c, T, tol) - c.P, None if cut else 0
                end = max(end, c.P + c.slot)
    if D is not None:
        if end > D:  # an end rounded beyond the segment: clamp it
            for vl in voices.values():
                for v in vl:
                    for c in v:
                        if c.P >= D:
                            raise Unfit('onset beyond the segment')
                        if c.P + c.slot > D:
                            c.slot = D - c.P
        end = D

    top = None
    if VEL_TOL:
        top = shared_velocity([v for vl in voices.values() for v in vl], VEL_TOL)

    sws = []
    for t, ch, ctl, on in sw:
        s = (snap_control(t, T),) if ctl == 'tool' else snap(t, T, tol)
        if s is None:
            raise Unfit('switch %d' % t)
        if final and s[0] >= end and not on:
            continue  # released at the end by the console
        sws.append((max(F(0), min(s[0], end)), ch, ctl, on))  # e.g. a pedal before the first note

    fields = []
    for ch in sorted(voices):
        vl = sorted(voices[ch], key=lambda v: -v[0].pitch())
        for k, v in enumerate(vl):
            fields.append(write_field(v, ch, end, [], T, top or 64))
    # switches (pedal...) and controls in a line of their own: rests, switches and controls
    for ch in sorted(set(x[1] for x in sws)):
        fields.append(write_field([], ch, end, [x for x in sws if x[1] == ch], T, top or 64))
    head = '_tempo(%s) ' % frac(tempo)
    if top is not None and top != TOP_VEL[0]:
        head += '_vel(%d) ' % top
        TOP_VEL[0] = top
    return '%s{%s, %s}' % (head, frac(end), ', '.join(fields))


def shared_velocity(voices, tol):
    """Velocities of the voices of an expression averaged over groups (smooth_velocities()),
    and the velocity written before the expression, which its fields inherit: the one that
    the most first groups of its voices can take (within +/- tol of all their values), the
    velocity already in force preferred. Those groups take it, so their field needs no
    _vel() at its start."""
    firsts = [smooth_velocities(v, tol) for v in voices]
    firsts = [g for g in firsts if g and g[1]]
    if not firsts:
        return TOP_VEL[0]

    def fits(V, g):
        return all(abs(x - V) <= tol for x in g[1])

    cands = [TOP_VEL[0]] + sorted(set(int(round(sum(g[1]) / len(g[1]))) for g in firsts))
    V = max(cands, key=lambda V: (sum(fits(V, g) for g in firsts), V == TOP_VEL[0]))
    for cs, vals in firsts:
        if fits(V, (cs, vals)):
            for c in cs:
                c.vel = V
                if getattr(c, 'vels', None):
                    c.vels = [V] * len(c.vels)
    return V


def smooth_velocities(v, tol):
    """Velocities of a voice (chords in order) averaged over groups: consecutive chords whose
    velocities all lie within +/- tol of their mean get the mean, so a single _vel() is
    written for the group. The velocities of a recording are estimates (of the transcription
    model), and patterns played evenly come out with small random differences. A tied
    continuation sends no NoteOn: it takes the value of its group, whatever it is."""
    groups = []
    cur, vals = [], []
    for c in v:
        if not hasattr(c, 'raw'):
            c.raw = (c.vel, list(getattr(c, 'vels', None) or []))
        c.vel, vs = c.raw[0], c.raw[1]
        if vs:
            c.vels = list(vs)
        mine = [] if c.tie_in else list(vs or [c.vel])
        if mine and max(mine) - min(mine) > 2 * tol:
            # a chord whose notes differ more (e.g. a melody note louder than its
            # accompaniment) keeps its velocities
            if cur:
                groups.append((cur, vals))
            groups.append(([c], []))
            cur, vals = [], []
            continue
        if cur and mine and max(vals + mine) - min(vals + mine) > 2 * tol:
            groups.append((cur, vals))
            cur, vals = [], []
        cur.append(c)
        vals += mine
    if cur:
        groups.append((cur, vals))
    for cs, vals in groups:
        if not vals:
            if not cs[0].tie_in:
                continue  # a chord keeping its velocities
            vals = [c.vel for c in cs]
        mean = int(round(sum(vals) / len(vals)))
        for c in cs:
            c.vel = mean
            if getattr(c, 'vels', None):
                c.vels = [mean] * len(c.vels)
    # the first group sending NoteOns (not only tied continuations)
    return next((g for g in groups if g[1]), None)


def write_field(v, ch, end, sws, T=None, vel0=64):
    """Text of a field: the chords of voice v, or the switches and controls sws. Every note
    sends the values of the controllers of its field when it starts, so each gets the values
    of its channel (all of them at the first note of the field). A rest sends only the values
    written right before it: those of the controls of the field of the switches."""
    # [start, duration, text or None (rest), tools, values of the controllers or None]
    items = []

    pos = F(0)
    vel = vel0
    leg = 0
    for c in v:
        if c.P > pos:
            items.append([pos, c.P - pos, None, '', None])
        tools = ''
        if c.vel != vel and not (VEL_TOL and c.tie_in):  # a tied continuation sends no NoteOn
            tools += '_vel(%d) ' % c.vel
            vel = c.vel
        if c.legato is not None and c.legato != leg:
            tools += '_legato(%d) ' % c.legato
            leg = c.legato
        names = [('&' if c.tie_in else '') + note_name(k) + ('&' if c.tie_out else '') for k in c.keys]
        vels = getattr(c, 'vels', None)
        if vels and len(names) > 1 and len(set(vels)) > 1:
            # notes of a chord with their own velocities: each field of the chord keeps
            # its value (ZZVEL is written _vel after the scoping pass)
            names = [n if v == c.vel else 'ZZVEL(%d) %s' % (v, n) for n, v in zip(names, vels)]
        txt = names[0] if len(names) == 1 else '{' + ','.join(names) + '}'
        # a tied continuation is not a new object: nothing to send
        items.append([c.P, c.slot, txt, tools, None if c.tie_in else getattr(c, 'cst', None)])
        pos = c.P + c.slot
    if pos < end:
        items.append([pos, end - pos, None, '', None])
    for t, swch, ctl, on in sorted(sws, key=lambda x: x[0]):  # stable: input order
        cst = None
        if ctl == 'tool':
            script, cst = on
            tool = script + ' ' if script else ''
        else:
            tool = '_switch%s(%d,%d) ' % ('on' if on else 'off', ctl, swch)
        for i, it in enumerate(items):
            if it[0] == t:
                it[3] = it[3] + tool  # in date order: an off then an on at the same date
                if cst:
                    it[4] = cst
                break
            if it[0] < t < it[0] + it[1] and it[2] is None:
                items.insert(i + 1, [t, it[0] + it[1] - t, None, tool, cst])
                it[1] = t - it[0]
                break
        else:
            if t >= end:
                items.append([end, F(0), None, tool, cst])
            else:
                raise Unfit('switch inside a note')
    fstate = {}  # values of the controllers in the field
    for it in items:
        if it[4]:
            it[3] = tools_before(it[4], fstate) + it[3]
    out = []
    i = 0
    n = len(items)
    while i < n:
        it = items[i]
        d = it[1]
        if d == 0:  # a switch at the end
            out.append(it[3].strip())
            i += 1
            continue
        if it[2] is None and not it[3]:
            out.append(frac(d))
            i += 1
            continue
        if d == 1:
            out.append(it[3] + (it[2] or '-'))
            i += 1
            continue
        j = i + 1
        while j < n and items[j][1] == d:
            j += 1
        run = items[i:j]
        if len(run) == 1:
            if it[2] is None:
                out.append(it[3] + frac(d))
            elif it[2].startswith('{'):  # chord: {d,A,B} ('{A,B} _' is not prolonged)
                out.append('%s{%s,%s' % (it[3], frac(d), it[2][1:]))
            else:  # not 'X _': the console loses '_' under some tempos (e.g. 11/5)
                out.append('%s{%s,%s}' % (it[3], frac(d), it[2]))
        else:
            body = ' '.join((x[3] if k else '') + (x[2] or '-') for k, x in enumerate(run))
            out.append('%s{%s,%s}' % (run[0][3], frac(d * len(run)), body))
        i = j
    head = '_chan(%d) ' % ch if ch != 1 else ''
    return fix_scoping(head + ' '.join(out), vel0).replace('ZZVEL(', '_vel(')


def fix_scoping(text, vel0=64):
    """_vel() and _legato() inside {...} do not last after it: re-emit the
    value they set, which the following notes expect. The same for controllers."""
    out = []
    restored = set()  # indices of the values written again after an expression
    depth = 0
    cur = {'vel': str(vel0), 'legato': '0', 'volume': None, 'pan': None, 'pitchbend': None, 'press': None, 'mod': None}
    saved = None
    for tok in text.split(' '):
        if not tok:
            continue
        if depth == 0 and '{' in tok:
            saved = dict(cur)
        out.append(tok)
        for name in cur:
            key = '_%s(' % name
            k = tok.find(key)
            while k >= 0:
                cur[name] = tok[k + len(key):tok.index(')', k)]
                k = tok.find(key, k + 1)
        depth += tok.count('{') - tok.count('}')
        if depth == 0 and saved is not None:
            for name in cur:
                if cur[name] != saved[name]:
                    restored.add(len(out))
                    out.append('_%s(%s)' % (name, cur[name]))
            saved = None
    # at the end of the field, nothing follows them
    while out and len(out) - 1 in restored:
        restored.discard(len(out) - 1)
        out.pop()
    # '_legato(20) _legato(0)': only the last of consecutive tools of a kind counts
    clean = []
    for tok in out:
        if clean and tok.startswith('_') and clean[-1].split('(')[0] == tok.split('(')[0] \
                and tok.split('(')[0] in ('_vel', '_legato', '_volume', '_pan', '_pitchbend', '_press', '_mod'):
            clean[-1] = tok
        else:
            clean.append(tok)
    return ' '.join(clean)


if __name__ == '__main__':
    args = sys.argv[1:]
    tol = float(args[args.index('--tol') + 1]) if '--tol' in args else 40.0
    t = transcribe(args[0], tol, '--debug' in args)
    if t is None:
        print('FAILED', file=sys.stderr)
        sys.exit(1)
    print(t)
