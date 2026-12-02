"""A whole piece as a succession of phrases with nested structures and rests.

Harm Visser's "Waves" (-gr.Visser.Waves) is a sequence of phrases, each built by imbedding
(e.g. {5, A B {3, A B {3, A B C D} C D} C D}), separated by rests of 1, 1/2 or 1/4 beat.
nested.py reads one phrase; this module finds the phrases of a whole piece:

1. Grid of the phrases. The beat on which phrases and rests start is found as in
   calculatePeriod() of php/capture_analysis.php (Bernard Bel's period search): every
   candidate period from 150 to 800 ms (step 0.5 ms) is scored by the onsets falling on its
   multiples (within 12 ms), minus the share expected by chance (24 ms / period). Inner notes
   of nested phrases fall on fractions such as 5/7 or 15/49 of the beat, so they score on no
   grid, while the starts of phrases score on the grid of the smallest rest (a quarter beat
   in "Waves": 312.5 ms, beat 1250 ms, tempo 4/5). The 6 best periods are tried, and the one
   whose phrases cost least (step 2) is kept.
2. Phrases. Only onsets on that grid can start a phrase. A dynamic programme cuts the notes
   at such onsets into phrases, each read as a nested structure (parse_phrase below), possibly
   followed by a rest when its last note ends on the grid before the next phrase. The cost
   favours few phrases and few levels; a phrase that can't be read is written note by note.
3. Each phrase is a tree of levels: runs of equal times between onsets give the speeds
   (runs_of below); a level with speed u owns the runs of that speed in its span, the other
   runs form inner levels, which may follow each other (siblings) and must each last a whole
   number (1 to 36) of units of their parent. All readings of the runs are tried (dynamic
   programme on spans), the one with fewest levels kept, then checked: every onset within
   25 ms of its position.
4. Text: _tempo(1000/beat) then the phrases {D, ...} (D in beats, a simple fraction) and the
   rests; notes struck together (within 15 ms) are written {A,B}; _vel() where it changes,
   _legato() per phrase from the note ends.

transcribe_phrases(notes) returns the score text (without _mm) or None: None also when more than
10 % of the events are chords, when less than 80 % of the events are in phrases read as nested
structures, or when no phrase has an inner level. The caller plays it and compares it with the
input.
"""
from fractions import Fraction

from nested import note_name


# Inner levels of whole pieces may be very fast (80 to 160 ms between notes in "Waves"), so
# speeds are told apart more finely than in nested.py: the console's onsets are within 5 ms
# of their exact dates (10 ms quantization), with a small drift, so a run of equal speed keeps
# its onsets within 9 ms of a straight line (80 then 100 ms deviate by 10), and two speeds differ when their means differ by more than 11 ms
# (or 3 %).

def same(a, b):
    return abs(a - b) <= max(11.0, 0.03 * max(a, b))


def runs_of(iois):
    """Runs of equal times between onsets: (first index, count, mean)."""
    t = [0.0]
    for d in iois:
        t.append(t[-1] + d)
    runs = []
    s = 0
    for i in range(1, len(iois)):
        u = (t[i + 1] - t[s]) / (i + 1 - s)
        if all(abs(t[s] + (k - s) * u - t[k]) <= 9 for k in range(s, i + 2)) \
                and same(iois[i], u) and same(iois[s], u):
            continue
        runs.append((s, i - s, (t[i] - t[s]) / (i - s)))
        s = i
    runs.append((s, len(iois) - s, (t[-1] - t[s]) / (len(iois) - s)))
    return runs

MAX_PHRASE = 150      # events in a phrase
GRID_TOL = 12.0       # ms, onset on the grid of phrases
FIT_TOL = 25.0        # ms, onsets of a phrase against its structure


# ------------------------------------------------------------------ grid of the phrases

def grid_periods(onsets, lo=150.0, hi=800.0, step=0.5, count=6):
    """Periods whose multiples hold the most onsets beyond chance (after calculatePeriod()):
    the best of each region of 3 %, best first."""
    scored = []
    n = len(onsets)
    p = lo
    while p <= hi:
        hit = 0
        for t in onsets:
            r = t % p
            if min(r, p - r) <= GRID_TOL:
                hit += 1
        scored.append((hit / n - min(1.0, 2 * GRID_TOL / p), p))
        p += step
    scored.sort(reverse=True)
    out = []
    for sc, p in scored:
        if all(abs(p / q - 1) > 0.03 for _, q in out):
            out.append((sc, p))
        if len(out) == count:
            break
    return [(p, sc) for sc, p in out]


def on_grid(t, g, tol=GRID_TOL):
    r = t % g
    return min(r, g - r) <= tol


# ------------------------------------------------------------------ one phrase

class Level:
    def __init__(self, cls):
        self.cls = cls
        self.items = []   # event indices (int) and inner levels
        self.D = None

    def units(self):
        return sum(1 if isinstance(x, int) else x.D for x in self.items)


def classes_of(runs):
    """Speed classes of the runs: [class of each run], [mean unit of each class]."""
    order = sorted(range(len(runs)), key=lambda r: runs[r][2])
    cls = [None] * len(runs)
    means = []
    for r in order:
        u, c = runs[r][2], runs[r][1]
        if means and same(means[-1][0], u):
            m, w = means[-1]
            means[-1] = ((m * w + u * c) / (w + c), w + c)
        else:
            means.append((u, c))
        cls[r] = len(means) - 1
    return cls, [m for m, _ in means]


def parse_phrase(iois):
    """Tree of levels for the times between onsets (the last one up to the end), or None."""
    runs = runs_of(iois)
    R = len(runs)
    if R > 40:
        return None
    rcls, unit = classes_of(runs)
    dur = [0.0]
    for s, c, _ in runs:
        dur.append(dur[-1] + sum(iois[s:s + c]))
    memo_level = {}
    memo_kids = {}

    def level(i, j, k, root=False):
        """Runs i..j-1 as one level of class k: (cost, tree) or None."""
        key = (i, j, k, root)
        if key in memo_level:
            return memo_level[key]
        res = None
        own = sum(runs[r][1] for r in range(i, j) if rcls[r] == k)
        if own >= (1 if root else 2):
            parts = []   # ('own', r) or ('kids', a, b)
            r = i
            ok = True
            while r < j:
                if rcls[r] == k:
                    parts.append(('own', r))
                    r += 1
                else:
                    a = r
                    while r < j and rcls[r] != k:
                        r += 1
                    parts.append(('kids', a, r))
            cost = 1
            items = []
            for p in parts:
                if p[0] == 'own':
                    s, c, _ = runs[p[1]]
                    items += list(range(s, s + c))
                else:
                    kd = kids(p[1], p[2], k)
                    if kd is None:
                        ok = False
                        break
                    cost += kd[0]
                    items += kd[1]
            if ok:
                lev = Level(k)
                lev.items = items
                res = (cost, lev)
        memo_level[key] = res
        return res

    def kids(a, b, k):
        """Runs a..b-1 (none of class k) as one or more inner levels of a level of class k."""
        key = (a, b, k)
        if key in memo_kids:
            return memo_kids[key]
        best = None
        for c in range(a + 1, b + 1):
            D_real = (dur[c] - dur[a]) / unit[k]
            D = round(D_real)
            if D < 1 or D > 36 or abs(D_real - D) > max(0.05 * D, 0.1):
                continue
            one = None
            for k2 in set(rcls[a:c]):
                if k2 == k:
                    continue
                lv = level(a, c, k2)
                if lv is not None and (one is None or lv[0] < one[0]):
                    one = lv
            if one is None:
                continue
            if c == b:
                rest = (0, [])
            else:
                rest = kids(c, b, k)
                if rest is None:
                    continue
            # a level costs 1, plus a little for a duration far from a whole number or large
            cost = one[0] + rest[0] + 2 * abs(D_real - D) / D + 0.01 * D
            if best is None or cost < best[0]:
                lev = Level(one[1].cls)   # a copy: the memoised level may serve another parent
                lev.items = one[1].items
                lev.D = D
                best = (cost, [lev] + rest[1])
        memo_kids[key] = best
        return best

    roots = []
    for k in set(rcls):
        lv = level(0, R, k, root=True)
        if lv is not None:
            roots.append(lv)
    roots.sort(key=lambda r: r[0])
    for cost, root in roots:
        r = check(root, iois)
        if r is not None:
            return cost, root, r
    return None


def check(root, iois):
    """Duration of the phrase if every onset is within FIT_TOL of its place, else None."""
    # exact positions in units of the root, then the unit fitted to the onsets
    pos = {}

    def place(lev, start, u):
        t = start
        for x in lev.items:
            if isinstance(x, int):
                pos[x] = t
                t += u
            else:
                place(x, t, u * x.D / x.units())
                t += u * x.D
        return t

    N = place(root, Fraction(0), Fraction(1))
    t = [0.0]
    for d in iois:
        t.append(t[-1] + d)
    xs = [float(pos[i]) for i in range(len(iois))] + [float(N)]
    sxx = sum(x * x for x in xs)
    u = sum(x * y for x, y in zip(xs, t)) / sxx
    if any(abs(u * x - y) > FIT_TOL for x, y in zip(xs[:-1], t[:-1])) or abs(u * xs[-1] - t[-1]) > 2 * FIT_TOL:
        return None
    return u * float(N)


# ------------------------------------------------------------------ the piece

def events_of(notes):
    """Notes struck together (within 15 ms) as one event: (onset, [notes])."""
    ev = []
    for n in sorted(notes):
        if ev and n[0] - ev[-1][0] <= 15:
            ev[-1][1].append(n)
        else:
            ev.append((n[0], [n]))
    return ev


def legato_of(ev, iois):
    ratios = sorted((e[1][0][1] - e[1][0][0]) / d for e, d in zip(ev, iois) if d > 0)
    if not ratios:
        return 0
    L = int(round((ratios[len(ratios) // 2] - 1) * 20)) * 5
    if abs(L) <= 5:
        L = 0
    return max(0, min(L, 200))  # the console accepts no negative _legato()


def simple(x, maxden=64):
    return Fraction(x).limit_denominator(maxden)


def transcribe_phrases(notes, debug=False):
    if len(notes) < 6 or len(set(n[2] for n in notes)) != 1:
        return None
    ev = events_of(notes)
    m = len(ev)
    if sum(1 for e in ev if len(e[1]) > 1) > 0.1 * m:
        return None   # mostly chords: not a melodic line
    t0 = ev[0][0]
    on = [e[0] - t0 for e in ev]
    best = None
    for g, score in grid_periods(on):
        r = segment(ev, on, g)
        if debug:
            print('grid %.1f ms (score %.2f): %s' % (g, score, 'no segmentation' if r is None else
                  'cost %.0f, %d phrases' % (r[0], len(r[1]))))
        if r is not None and (best is None or r[0] < best[0]):
            best = (r[0], r[1], g)
    if best is None:
        return None
    _, items, g = best
    # only for pieces that are explained this way: most notes in phrases read as nested
    # structures, at least one inner level
    read = sum(it[2] - it[1] for it in items if it[0] == 'phrase')
    inner = any(isinstance(x, Level) for it in items if it[0] == 'phrase' for x in it[3].items)
    if read < 0.8 * m or not inner:
        return None
    return write(items, ev, on, g, debug)


def segment(ev, on, g):
    """Phrases of the piece with phrases starting on the grid g: (cost, items) or None."""
    m = len(ev)
    cand = [k for k in range(m) if on_grid(on[k], g)]
    if not cand or cand[0] != 0:
        cand = [0] + cand
    cand.append(m)
    dp = {0: (0.0, None)}
    for bi, b in enumerate(cand[1:], 1):
        for ai in range(bi - 1, -1, -1):
            a = cand[ai]
            if b - a > MAX_PHRASE:
                break
            if a not in dp:
                continue
            seg = ev[a:b]
            iois = [on[k + 1] - on[k] for k in range(a, b - 1)]
            L = legato_of(seg[:-1], iois) if iois else 0
            last = seg[-1][1][0]
            est = (last[1] - last[0]) / (1 + L / 100.0)
            options = []
            if b < m:
                options.append(('joined', iois + [on[b] - on[b - 1]]))
            if b == m or not same(est, on[b] - on[b - 1]):
                options.append(('rest', iois + [est]))
            for kind, io in options:
                if min(io) < 30:
                    continue
                p = parse_phrase(io)
                if p is not None:
                    cost, root, T = p
                    end = on[a] + T
                    if kind == 'rest' and b < m:
                        if not on_grid(end, g, 2 * GRID_TOL) or on[b] - end < g / 2:
                            continue
                    c = dp[a][0] + 3 + 3 * cost
                    item = ('phrase', a, b, root, T, L)
                else:
                    if kind == 'rest' and b < m:
                        continue
                    c = dp[a][0] + 3 + 4 * (b - a)
                    item = ('notes', a, b, io, L)
                if b not in dp or c < dp[b][0]:
                    dp[b] = (c, (a, item))
    if m not in dp:
        return None
    items = []
    b = m
    while b:
        a, item = dp[b][1]
        items.append(item)
        b = a
    items.reverse()
    return dp[m][0], items


def write(items, ev, on, g, debug):
    m = len(ev)
    # the beat: the multiple of the grid giving the simplest durations
    spans = []
    for it in items:
        a, b = it[1], it[2]
        T = it[4] if it[0] == 'phrase' else sum(it[3])
        spans.append(T)
        if b < m and on[b] - (on[a] + T) > 30:
            spans.append(on[b] - (on[a] + T))
    best = None
    for k in (1, 2, 3, 4, 6, 8):
        P = g * k
        cost = sum(simple(s / P, 16).denominator for s in spans)
        if best is None or cost < best[0]:
            best = (cost, P)
    P = best[1]
    tempo = simple(1000.0 / P, 12)
    if abs(float(tempo) * P / 1000.0 - 1) > 0.01:
        tempo = simple(1000.0 / P, 1000)
    P = 1000.0 / float(tempo)
    if debug:
        print('beat %.1f ms, tempo %s, %d phrases' % (P, tempo, len(items)))
    out = ['_tempo(%s)' % tempo] if tempo != 1 else []
    state = {'vel': 64}

    def snap(end):
        """An end of phrase within 25 ms of the grid is put on it."""
        q = round(end / g) * g
        return q if abs(q - end) <= 25 else end

    for it in items:
        a, b = it[1], it[2]
        if it[0] == 'phrase':
            root, T, L = it[3], it[4], it[5]
            end = on[b] if (b < m and on[b] - (on[a] + T) <= 30) else snap(on[a] + T)
            T = end - on[a]
            for lev, dur in split_root(root, a, on, on[a], T, P):
                out.append(level_text(lev, ev, a, state, beats(dur / P, P), L))
        else:
            io, L = it[3], it[4]
            T = sum(io)
            end = on[b] if (b < m and on[b] - (on[a] + T) <= 30) else snap(on[a] + T)
            T = end - on[a]
            parts = ['_legato(%d)' % L] if L else []
            for k, d in zip(range(a, b), io):
                parts.append(note_text(ev[k], state))
                parts[-1] = '{%s, %s}' % (beats(d / P, P), parts[-1])
            out.append('{%s, %s}' % (beats(T / P, P), ' '.join(parts)))
        if b < m:
            gap = on[b] - (on[a] + T)
            if gap > 30:
                out.append(str(beats(gap / P, P)))
    return ' '.join(out)


def first_event(lev):
    x = lev.items[0]
    return x if isinstance(x, int) else first_event(x)


def split_root(root, a, on, t0, T, P):
    """Phrases that follow each other at the same speed are read as a single level: they are
    cut again where an item of the root (a note or an inner level) starts a whole number of
    beats after the start t0, if both parts contain inner levels. Returns [(level, duration ms)]."""
    items = root.items
    for k in range(1, len(items)):
        x = items[k]
        first = x if isinstance(x, int) else first_event(x)
        d = on[a + first] - t0
        n = round(d / P)
        if n < 1 or abs(d - n * P) > 20:
            continue
        left, right = items[:k], items[k:]
        if not any(isinstance(y, Level) for y in left) or not any(isinstance(y, Level) for y in right):
            continue
        l1 = Level(root.cls)
        l1.items = left
        l2 = Level(root.cls)
        l2.items = right
        return [(l1, n * P)] + split_root(l2, a, on, t0 + n * P, T - n * P, P)
    return [(root, T)]


def beats(x, P):
    """x beats as a simple fraction (within 15 ms), else a closer one."""
    f = simple(x, 16)
    if abs(float(f) - x) * P > 15:
        f = simple(x, 1000)
    return f


def note_text(e, state):
    v = e[1][0][4]
    pre = ''
    if v != state['vel']:
        pre = '_vel(%d) ' % v
        state['vel'] = v
    names = [note_name(n[3]) for n in e[1]]
    return pre + (names[0] if len(names) == 1 else '{' + ','.join(names) + '}')


def level_text(lev, ev, a, state, D, L=0):
    parts = ['_legato(%d)' % L] if L else []
    saved = state['vel']
    for x in lev.items:
        if isinstance(x, int):
            parts.append(note_text(ev[a + x], state))
        else:
            parts.append(level_text(x, ev, a, state, x.D))
    text = '{%s, %s}' % (D, ' '.join(parts))
    state['vel'] = saved
    return text


if __name__ == '__main__':
    import sys
    from midiread import load
    n, _ = load(sys.argv[1])
    print(transcribe_phrases(n, debug=True))
