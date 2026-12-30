"""Recognition of nested polymetric structures in a melodic line.

A line such as Harm Visser's "Waves" (-gr.Visser.Waves) is built by imbedding:

    {5, A B {3, A B {3, A B C D} C D} C D}

Each level plays its notes at a speed of its own (its "unit": the time between two of its
notes), and an inner expression takes a whole number of units of the level around it.
The exact method writes such a line with one tempo cut in bars, which loses the structure.

transcribe_nested(notes) reads the line from the times between onsets:
1. Runs of equal times between onsets (within 3 % or 12 ms) give the units.
2. The runs are read with a stack of levels: a unit not found among the open levels opens
   an inner level; a unit equal to that of an open level closes the levels above it.
   So A B (u1) A B (u2) A B C D (u3) C D (u2) C D (u1) gives three nested levels.
3. Each inner level must last a whole number (1 to 24) of units of its parent, and every
   level must have at least 2 notes of its own, otherwise the line is not such a structure
   and nothing is returned.
4. The unit of the outer level is fitted to all onsets (least squares), and its duration in
   beats D1 (2 to 16) is chosen so that the tempo D1 / duration is a simple fraction (within
   1.5 %): smallest numerator + denominator + D1, D1 different from the number of units.
5. _legato() is read from note ends: (end - onset) / unit - 1, the median of all notes.

Returns the score text (without _mm), or None if the notes are not a single line (one
channel, onsets at least 30 ms apart, 3 to 200 notes) or no structure fits.
The caller plays the result and compares it with the input, so a wrong guess is rejected.
"""
from fractions import Fraction

NAMES = ['C', 'C#', 'D', 'D#', 'E', 'F', 'F#', 'G', 'G#', 'A', 'A#', 'B']


def note_name(k):
    # keys 0 to 11 are C00 to B00 in the console (2026-12-30: written C-1 to B-1, they were lost)
    return NAMES[k % 12] + (str(k // 12 - 1) if k >= 12 else '00')


def same(a, b):
    return abs(a - b) <= max(15.0, 0.04 * max(a, b))


class Level:
    def __init__(self, unit, parent=None):
        self.unit = unit          # measured time between two notes of the level (ms)
        self.parent = parent
        self.items = []           # note indices (int) and inner levels (Level)
        self.D = None             # duration in units of the parent
        self.pos = None           # exact unit relative to the outer unit (Fraction)

    def notes(self):
        return sum(1 for x in self.items if isinstance(x, int))

    def all_notes(self):
        out = []
        for x in self.items:
            out += [x] if isinstance(x, int) else x.all_notes()
        return out


def runs_of(iois):
    """Runs of equal inter-onset intervals: (first index, count, mean).
    A run grows while all its onsets stay within 11 ms of the straight line from its first
    onset to its last one (onsets are quantized to 10 ms, so intervals vary by up to 10 ms)."""
    t = [0.0]
    for d in iois:
        t.append(t[-1] + d)
    runs = []
    s = 0
    for i in range(1, len(iois)):
        u = (t[i + 1] - t[s]) / (i + 1 - s)
        if all(abs(t[s] + (k - s) * u - t[k]) <= 11 for k in range(s, i + 2)) \
                and same(iois[i], u) and same(iois[s], u):
            continue
        runs.append((s, i - s, (t[i] - t[s]) / (i - s)))
        s = i
    runs.append((s, len(iois) - s, (t[-1] - t[s]) / (len(iois) - s)))
    return runs


def build_tree(iois):
    root = None
    stack = []
    for s, c, u in runs_of(iois):
        if not stack:
            root = Level(u)
            stack.append(root)
        else:
            j = next((j for j in range(len(stack) - 1, -1, -1) if same(stack[j].unit, u)), None)
            if j is not None:
                del stack[j + 1:]
            else:
                lev = Level(u, stack[-1])
                stack[-1].items.append(lev)
                stack.append(lev)
        top = stack[-1]
        top.items += list(range(s, s + c))
        # refine the unit with all its notes
        n = sum(1 for x in top.items if isinstance(x, int))
        top.unit = (top.unit * (n - c) + u * c) / n if n > c else u
    return root


def assign_durations(level, iois):
    """D of each inner level in units of its parent; False if not a whole number."""
    for x in level.items:
        if isinstance(x, Level):
            span = sum(iois[i] for i in x.all_notes())
            r = span / level.unit
            D = round(r)
            if D < 1 or D > 24 or abs(r - D) > max(0.06 * D, 0.08):
                return False
            x.D = D
            if not assign_durations(x, iois):
                return False
    return True


def units_of(level):
    return level.notes() + sum(x.D for x in level.items if isinstance(x, Level))


def positions(level, start, unit, out):
    """Exact onset of every note, in units of the outer level."""
    level.pos = unit
    t = start
    for x in level.items:
        if isinstance(x, int):
            out[x] = t
            t += unit
        else:
            inner = unit * x.D / units_of(x)
            positions(x, t, inner, out)
            t += unit * x.D
    return t


def simplest_tempo(D1, T):
    """Tempo D1 beats in T ms as the simplest fraction within 1.5 %, with its error."""
    r = D1 * 1000.0 / T
    best = None
    for den in range(1, 13):
        num = round(r * den)
        if num < 1:
            continue
        err = abs(num / den - r) / r
        if err <= 0.015 and (best is None or (num + den, err) < (best[0].numerator + best[0].denominator, best[1])):
            best = (Fraction(num, den), err)
    return best


def text_of(level, notes, state, D=None):
    parts = []
    for x in level.items:
        if isinstance(x, int):
            v = notes[x][4]
            if v != state['vel']:
                parts.append('_vel(%d)' % v)
                state['vel'] = v
            parts.append(note_name(notes[x][3]))
        else:
            saved = state['vel']
            parts.append(text_of(x, notes, state, x.D))
            state['vel'] = saved
    return '{%d, %s}' % (D, ' '.join(parts))


def transcribe_nested(notes):
    if not 3 <= len(notes) <= 200:
        return None
    notes = sorted(notes)
    if len(set(n[2] for n in notes)) != 1:
        return None
    ons = [n[0] for n in notes]
    iois = [b - a for a, b in zip(ons, ons[1:])]
    if min(iois) < 30:
        return None
    # legato from the notes that are not the last: their own unit is their ioi
    ratios = sorted((n[1] - n[0]) / d for n, d in zip(notes, iois))
    ratio = ratios[len(ratios) // 2]
    legato = int(round((ratio - 1) * 20)) * 5  # multiple of 5 %
    if abs(legato) <= 5:
        legato = 0
    legato = max(0, min(legato, 200))  # the console accepts no negative _legato()
    last = (notes[-1][1] - notes[-1][0]) / (1 + legato / 100.0)
    iois.append(last)
    root = build_tree(iois)
    if not assign_durations(root, iois):
        return None
    # a level with a single note of its own is only a longer or shorter note: such
    # "staircases" (notes of growing durations) are not nested structures
    def own_notes_ok(level):
        return level.notes() >= 2 and all(own_notes_ok(x) for x in level.items if isinstance(x, Level))
    if not own_notes_ok(root):
        return None
    # the outer unit fitted to all onsets: onset = t0 + u * position
    pos = {}
    N = positions(root, Fraction(0), Fraction(1), pos)
    xs = [float(pos[i]) for i in range(len(notes))]
    mx = sum(xs) / len(xs)
    my = sum(ons) / len(ons)
    sxx = sum((x - mx) ** 2 for x in xs)
    if sxx == 0:
        return None
    u = sum((x - mx) * (y - my) for x, y in zip(xs, ons)) / sxx
    if any(abs(my + u * (x - mx) - y) > 25 for x, y in zip(xs, ons)):
        return None
    T = u * float(N)
    # D1: the simplest tempo, preferring tempo 1, then small D1
    best = None
    for D1 in range(2, 17):
        b = simplest_tempo(D1, T)
        if b is None:
            continue
        f, err = b
        # simplest tempo and smallest D1; D1 equal to the number of units of the outer
        # level makes its braces useless (the same notes at the tempo alone), so it comes last
        key = (D1 == int(N), f.numerator + f.denominator + D1, err)
        if best is None or key < best[0]:
            best = (key, D1, f)
    if best is None:
        return None
    _, D1, tempo = best
    state = {'vel': 64}
    head = []
    if tempo != 1:
        head.append('_tempo(%s)' % tempo)
    if notes[0][2] != 1:
        head.append('_chan(%d)' % notes[0][2])
    if legato:
        head.append('_legato(%d)' % legato)
    return ' '.join(head + [text_of(root, notes, state, D1)])


if __name__ == '__main__':
    import sys
    from midiread import load
    n, _ = load(sys.argv[1])
    print(transcribe_nested(n))
