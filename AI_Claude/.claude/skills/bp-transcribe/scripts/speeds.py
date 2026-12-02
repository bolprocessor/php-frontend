"""A line as a succession of runs, each at a speed of its own.

Harm Visser's "Shapes" (-gr.Visser.Shapes) is written with tempo changes inside its phrases:

    _tempo(7) C0 C2 C4 C6 _tempo(6) Bb4 G3 F2 B2 G3 _tempo(8) A2 B1 F#1 ...

so its notes fall on no common grid: the exact method cuts it into bars with fine fractions,
and the performance method into a tempo every two beats. This module reads such a line:

1. Runs of equal times between onsets (runs_of() of phrases.py: onsets within 9 ms of a
   straight line). Each run is written _tempo(r) followed by its notes, r (notes per second
   at _mm(60)) being the simplest fraction (denominator up to 12, else up to 100) that keeps
   every onset of the run within 12 ms of its date, the dates being added up from the start
   so that no error accumulates.
2. A run of a single interval longer than the run before it is the last note of that run
   followed by a rest, when the note is not longer than the notes of the run; otherwise it
   is a note with a speed of its own.
3. Notes struck together (within 15 ms) are written {A,B}; _vel() where the velocity changes;
   _staccato() or _legato() from the note ends (median of all notes).
4. Stretches where notes start while others sound (several voices, e.g. Part3 and Part4 of
   "Shapes") are written by the bar writer of the exact method (midi2bp.best_text()), with the
   duration of the stretch. Lines are cut at rests, each line in braces so that its tempo
   and articulation don't apply to the next one.

transcribe_speeds(notes) returns the score text (without _mm) or None: None if there are
several channels, if fewer than 70 % of the events are in runs of 3 intervals or more of
the single-line stretches, or if a several-voice stretch can't be written. The caller plays
the result and compares it with the input.
"""
import math
import re
from fractions import Fraction

import midi2bp
from phrases import runs_of, events_of, note_name


def note_text(e, state):
    """A note or a chord {A,B}, with _vel() where the velocity changes; a chord whose notes
    have different velocities (notes of two voices struck together) gets one in each field."""
    vels = [n[4] for n in e[1]]
    if len(set(vels)) > 1:
        return '{' + ', '.join('_vel(%d) %s' % (n[4], note_name(n[3])) for n in e[1]) + '}'
    pre = ''
    if vels[0] != state['vel']:
        pre = '_vel(%d) ' % vels[0]
        state['vel'] = vels[0]
    names = [note_name(n[3]) for n in e[1]]
    return pre + (names[0] if len(names) == 1 else '{' + ','.join(names) + '}')

FIT_TOL = 12.0      # ms, onsets of a run against its tempo
ABS_TOL = 45.0      # ms, onsets against the dates of the score
LINE_REST = 200.0   # ms, a rest at least this long ends a line of the score


def articulation(ev, iois):
    """_staccato(s) or _legato(l) from the median ratio note duration / time to the next onset."""
    ratios = sorted((e[1][0][1] - e[1][0][0]) / d for e, d in zip(ev, iois) if d > 0)
    if not ratios:
        return 1.0, ''
    r = ratios[len(ratios) // 2]
    p = int(round((r - 1) * 20)) * 5
    if abs(p) <= 5:
        return 1.0, ''
    if p < 0:
        p = max(p, -95)
        return 1 + p / 100.0, '_staccato(%d)' % -p
    p = min(p, 200)
    return 1 + p / 100.0, '_legato(%d)' % p


def tempo_cands(t0, onsets, count=8):
    """Possible tempos (notes per second) of a run, best first: (cost, tempo). The time between
    notes is fitted to all onsets of the run (least squares), since the first one may be off
    by a few ms, and a tempo must give it within FIT_TOL over the run. Simple tempos are
    preferred even if the dates drift by up to ABS_TOL from the onsets: the input was made by
    the console, whose own drift (10 to 20 ms) the same simple tempos reproduce, while a
    fraction fitting the onsets more closely (17/4 for 0.7 x 6 = 21/5) changes it."""
    n = len(onsets) - 1
    mk = n / 2.0
    mt = sum(onsets) / len(onsets)
    u = sum((k - mk) * (t - mt) for k, t in enumerate(onsets)) / sum((k - mk) ** 2 for k in range(n + 1))
    if u <= 0:
        return []
    r = 1000.0 / u
    cands = []
    for den in range(1, 101):
        num = round(r * den)
        if num < 1:
            continue
        f = Fraction(num, den)
        if f.denominator != den:
            continue
        step = 1000.0 / float(f)
        if abs(step - u) * n > FIT_TOL:
            continue
        err = max(abs(t0 + k * step - t) for k, t in enumerate(onsets))
        if err <= ABS_TOL:
            cands.append((abs(step - u) * n + math.log2(num * den) + 0.2 * err, f))
    return sorted(cands)[:count]


def lcm(*xs):
    out = 1
    for x in xs:
        out = out * x // math.gcd(out, x)
    return out


def rest_cands(ms, tempo, count=4):
    """Possible rests of ms milliseconds in beats of the current tempo, best first: (cost,
    fraction, error in ms). Rests of the score are simple in beats of the current tempo or
    in seconds (1/4 beat at _mm(60) is 3 beats at _tempo(12)."""
    r = Fraction(tempo)
    out = {}
    x = ms * float(r) / 1000.0
    for q in range(1, 17):
        for f in (Fraction(round(x * q), q), Fraction(round(ms / 1000.0 * q), q) * r):
            if f <= 0:
                continue
            err = abs(float(f) * 1000.0 / float(r) - ms)
            if err <= ABS_TOL:
                out[f] = (math.log2(f.numerator * f.denominator) + 0.2 * err, f, err)
    return sorted(out.values())[:count]


def poly_zones(ev, ratio):
    """(first, last) event indices of stretches where a note starts while another sounds."""
    marks = []
    for i in range(1, len(ev)):
        t = ev[i][0]
        for j in range(max(0, i - 40), i):
            if any(n[1] > t + 10 for n in ev[j][1]) and (ratio < 1.05 or j < i - 1):
                marks.append((j, i))
                break
    zones = []
    for j, i in marks:
        if zones and ev[j][0] - ev[zones[-1][1]][0] < 1500:
            zones[-1][0] = min(zones[-1][0], j)
            zones[-1][1] = max(zones[-1][1], i)
        else:
            zones.append([j, i])
    return zones


def write_line(ev, a, b, end, head, stats, beam=40):
    """Events a..b-1 of a single-line stretch, the last one followed by end (ms): list of lines.
    The tempos of the runs are chosen together (beam search): the reading of a run that
    looks best may make the dates of the next ones drift."""
    on = [e[0] for e in ev[a:b]] + [end]
    iois = [y - x for x, y in zip(on, on[1:])]
    # state: (cost, date of the next event in the score, tempo, unit in ms, plan, L), L being the
    # least common multiple of the numerators and denominators of the tempos so far: the
    # console places the notes of an item on a grid of that resolution, and tempos bringing
    # new prime factors (31/9, 50/17... instead of 0.49 x 7 = 343/100) make its compression
    # rate so large that the dates drift (25 ms in 17 s)
    states = [(0.0, on[0], None, None, (), stats['L'])]
    for s, c, u in runs_of(iois):
        new = []
        for cost, t, tempo, unit, plan, L in states:
            if c == 1 and unit is not None and iois[s] > unit + 40 \
                    and ev[a + s][1][0][1] - ev[a + s][1][0][0] <= unit * stats['ratio'] + 20:
                # last note of the run, then a rest
                for k, f, err in rest_cands(on[s + 1] - (t + unit), tempo):
                    t2 = t + unit + float(f) * 1000.0 / float(tempo)
                    if abs(t2 - on[s + 1]) > ABS_TOL:
                        continue
                    L2 = lcm(L, f.numerator, f.denominator)
                    new.append((cost + k + 6 * math.log2(L2 / L), t2, tempo, unit,
                                plan + (('rest', s, str(f), on[s + 1] - (t + unit)),), L2))
                continue
            for k, f in tempo_cands(t, on[s:s + c + 1]):
                L2 = lcm(L, f.numerator, f.denominator)
                new.append((cost + k + (0 if f == tempo else 1) + 6 * math.log2(L2 / L),
                            t + c * 1000.0 / float(f), f, 1000.0 / float(f), plan + (('run', s, c, f),), L2))
        if not new:
            return None
        new.sort(key=lambda x: x[0])
        states = new[:beam]
    plan = states[0][4]
    stats['L'] = states[0][5]
    lines = []
    parts = []
    state = {'vel': None}
    tempo = None
    for step in plan:
        if step[0] == 'rest':
            _, s, rt, rest = step
            parts.append(note_text(ev[a + s], state))
            if rt:
                parts.append(rt)
            if rest >= LINE_REST and s + 1 < len(iois):
                lines.append(parts)
                parts = []
                state = {'vel': None}
                tempo = None
            continue
        _, s, c, f = step
        if c >= 3:
            stats['in_runs'] += c
        if f != tempo:
            parts.append('_tempo(%s)' % f)
            tempo = f
        for k in range(s, s + c):
            parts.append(note_text(ev[a + k], state))
    if parts:
        lines.append(parts)
    return ['{%s}' % ' '.join(head + p) for p in lines]


def progression(groups, avail, i, j):
    """Onsets groups[i], groups[j], ... at equal times (each within 10 ms of the time predicted
    from the previous two, the time between them within 11 ms or 3 % of the first), among the
    groups that have notes available: list of group indices."""
    u0 = groups[j][0] - groups[i][0]
    out = [i, j]
    k = j
    while True:
        u = groups[out[-1]][0] - groups[out[-2]][0]
        t = groups[out[-1]][0] + u
        k += 1
        while k < len(groups) and groups[k][0] < t - 10:
            k += 1
        if k >= len(groups) or groups[k][0] > t + 10 or not avail[k]:
            return out
        if abs(groups[k][0] - groups[out[-1]][0] - u0) > max(11, 0.03 * u0):
            return out
        out.append(k)


def split_voices(notes, ratio):
    """Notes of a several-voice stretch as lines (lists of notes). Each line is a sequence of
    runs, a run being an arithmetic progression of onsets: the longest progressions are taken
    first, each with one note at each of its onsets (the one repeating the pitch two notes
    before, as in a trill, else the closest in pitch); notes left at an onset of a run are
    chords of that run. Runs are then chained into lines, a run continuing the line whose last
    run ends when it starts (within 20 ms), else the line that is free for the longest time."""
    import heapq
    groups = []
    for n in sorted(notes):
        if groups and n[0] - groups[-1][0] <= 15:
            groups[-1][1].append(n)
        else:
            groups.append((n[0], [n]))
    avail = [len(g[1]) for g in groups]
    heap = []
    for i in range(len(groups)):
        for j in range(i + 1, len(groups)):
            u = groups[j][0] - groups[i][0]
            if u < 50:
                continue
            if u > 450:
                break
            pr = progression(groups, avail, i, j)
            if len(pr) >= 3:
                heapq.heappush(heap, (-len(pr), i, j))
    runs = []  # (unit, [note per onset])
    claimed = set()
    while heap:
        ln, i, j = heapq.heappop(heap)
        if not avail[i] or not avail[j]:
            continue
        pr = progression(groups, avail, i, j)
        if len(pr) < -ln:
            if len(pr) >= 3:
                heapq.heappush(heap, (-len(pr), i, j))
            continue
        # notes much shorter than the articulation gives for this speed belong to a faster run
        # (a trill A#5 B4 A#5 B4 is not two runs A#5 A#5 and B4 B4 at half the speed)
        u = (groups[pr[-1]][0] - groups[pr[0]][0]) / (len(pr) - 1)
        durs = sorted(min(n[1] - n[0] for n in groups[k][1] if id(n) not in claimed) for k in pr)
        if durs[len(durs) // 2] < 0.7 * ratio * u:
            continue
        chosen = []
        for k in pr:
            free = [n for n in groups[k][1] if id(n) not in claimed]
            if len(chosen) >= 2:
                ref = chosen[-2][3]
            elif chosen:
                ref = chosen[-1][3]
            else:
                ref = free[0][3]
            n = min(free, key=lambda x: abs(x[3] - ref))
            chosen.append(n)
            claimed.add(id(n))
            avail[k] -= 1
        runs.append([pr, chosen])
    # notes left: chords of a run with an onset there, else runs of one note
    for k, g in enumerate(groups):
        for n in g[1]:
            if id(n) in claimed:
                continue
            owners = [r for r in runs if k in r[0]]
            if owners:
                r = min(owners, key=lambda r: abs(r[1][r[0].index(k)][3] - n[3]))
                r[1].append(n)
            else:
                runs.append([[k], [n]])
            claimed.add(id(n))
    # chain runs into lines
    def unit(r):
        return (groups[r[0][-1]][0] - groups[r[0][0]][0]) / (len(r[0]) - 1) if len(r[0]) > 1 else 0
    lines = []  # [notes, end of last run, last onset]
    for r in sorted(runs, key=lambda r: groups[r[0][0]][0]):
        t = groups[r[0][0]][0]
        best = None
        for ln in lines:
            if ln[2] >= t - 30:
                continue
            gap = t - ln[1]
            key = (0 if abs(gap) <= 20 else 1, abs(gap) if abs(gap) <= 20 else -gap)
            if gap >= -20 and (best is None or key < best[0]):
                best = (key, ln)
        if best is None:
            ln = [[], 0, 0]
            lines.append(ln)
        else:
            ln = best[1]
        ln[0] += r[1]
        ln[2] = groups[r[0][-1]][0]
        ln[1] = ln[2] + unit(r)
    return [sorted(ln[0]) for ln in lines]


def seconds(ms):
    """A duration in seconds (beats at _mm(60)) as a simple fraction."""
    f = Fraction(ms / 1000.0).limit_denominator(16)
    if abs(float(f) * 1000.0 - ms) > 6:
        f = Fraction(ms / 1000.0).limit_denominator(1000)
    return f


REST = re.compile(r'\d+(/\d+)?')


def field_duration(toks):
    """Duration in beats of tempo 1 of a voice written by write_line(), and its last tempo."""
    dur = Fraction(0)
    tempo = Fraction(1)
    depth = 0
    for x in toks:
        if x.startswith('_tempo('):
            tempo = Fraction(x[7:-1])
        elif x.startswith('_'):
            continue
        elif REST.fullmatch(x) and depth == 0:
            dur += Fraction(x) / tempo
        else:
            if depth == 0:
                dur += 1 / tempo
            depth += x.count('{') - x.count('}')
    return dur, tempo


def several_voices(notes, t0, t1, head, stats, debug=False):
    """A several-voice stretch from t0 to t1 (ms; None: the end of the piece) as a polymetric
    expression {voice1, voice2, ...}, each voice starting with a rest from t0 and written as
    runs by write_line(), up to t1. None if a voice can't be written."""
    voices = split_voices(notes, stats['ratio'])
    if t1 is None:
        t1 = max(n[1] for n in notes)
    fields = []
    for v in sorted(voices, key=lambda v: -len(v)):
        vev = events_of(v)
        got = write_line(vev, 0, len(vev), t1, [], stats)
        if got is None:
            if debug:
                print('# several voices %.1f-%.1f s: no tempo for a voice of %d notes' % (t0 / 1000, t1 / 1000, len(v)))
            return None
        lead = seconds(vev[0][0] - t0)
        toks = ([str(lead)] if lead else []) + ' '.join(x[1:-1] for x in got).split()
        fields.append(toks)
    # BP scales the fields of {...} to the duration of the first one: the last rest of each
    # voice is set so that all of them last the duration of the stretch, as a simple fraction
    D = seconds(t1 - t0)
    out = []
    for toks in fields:
        while toks and REST.fullmatch(toks[-1]):
            toks.pop()
        dur, tempo = field_duration(toks)
        x = (D - dur) * tempo
        if x > 0:
            # a simple rest within 5 ms: an exact one (378527/16380...) would make the grid of
            # the item very fine, and the scaling of the field by BP moves notes by a few ms only
            for k in (1, 2, 3, 4, 6, 8, 12, 16, 24, 32, 64, 1000):
                f = x.limit_denominator(k)
                if f > 0 and abs(f - x) / tempo * 1000 <= 5:
                    toks.append(str(f))
                    break
        out.append(' '.join(head + toks))
    fields = out
    if debug:
        print('# several voices %.1f-%.1f s: %d voices' % (t0 / 1000, t1 / 1000, len(fields)))
    return ', '.join(fields)


def transcribe_speeds(notes, debug=False):
    if len(notes) < 6 or len(set(n[2] for n in notes)) != 1:
        return None
    ev = events_of(notes)
    on = [e[0] for e in ev]
    iois = [y - x for x, y in zip(on, on[1:])]
    ratio, art = articulation(ev, iois)
    zones = poly_zones(ev, ratio)
    head = []
    if notes[0][2] != 1:
        head.append('_chan(%d)' % notes[0][2])
    if art:
        head.append(art)
    stats = {'ratio': ratio, 'in_runs': 0, 'L': 1}
    mono = 0
    lines = []
    pos = 0
    for z in zones + [None]:
        first = z[0] if z else len(ev)
        if first > pos:
            # last note of the piece: its own duration, without the articulation
            end = on[first] if z else ev[-1][0] + (ev[-1][1][0][1] - ev[-1][1][0][0]) / ratio
            got = write_line(ev, pos, first, end, head, stats)
            if got is None:
                if debug:
                    print('# no tempo for events %d-%d' % (pos, first))
                return None
            lines += got
            mono += first - pos
        if z is None:
            break
        last = z[1] + 1
        t0 = on[z[0]]
        t1 = on[last] if last < len(ev) else None
        text = several_voices([n for e in ev[z[0]:last] for n in e[1]], t0, t1, head, stats, debug)
        if text is None:
            zn = [(n[0] - t0, n[1] - t0) + tuple(n[2:]) for e in ev[z[0]:last] for n in e[1]]
            chords = midi2bp.make_chords(zn, 15.0)
            text, res = midi2bp.best_text(chords, [], 40.0, None if t1 is None else t1 - t0, final=t1 is None)
            if debug:
                print('# several voices %.1f-%.1f s, bar writer: %s' % (
                    t0 / 1000, (t1 or ev[-1][0]) / 1000, 'none' if text is None else 'residual %.1f ms' % res))
            if text is None:
                return None
        lines.append('{%s}' % text)
        pos = last
    if mono == 0 or stats['in_runs'] < 0.7 * mono:
        return None
    return '\n'.join(lines)


if __name__ == '__main__':
    import sys
    from midiread import load
    n, _ = load(sys.argv[1])
    print(transcribe_speeds(n, debug='--debug' in sys.argv))
