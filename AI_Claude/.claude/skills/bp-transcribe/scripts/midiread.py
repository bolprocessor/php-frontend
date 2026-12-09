"""Minimal standard MIDI file reader: events in milliseconds."""
import struct


def _vlq(b, i):
    v = 0
    while True:
        c = b[i]
        i += 1
        v = (v << 7) | (c & 0x7F)
        if not c & 0x80:
            return v, i


def _to_ms(raw, div, start=0.0, tempo=500000):
    """Events [(tick, order, kind, data)] -> ([(ms, status, d1, d2)], end in ms, tempo at the end).
    div: ticks per quarter note, or ms per tick for SMPTE timing (float, tempo changes then don't apply).
    The end is the date of the last event, e.g. the End of Track."""
    raw.sort(key=lambda r: (r[0], r[1]))

    def span(ticks):
        return ticks * div if isinstance(div, float) else ticks * tempo / div / 1000.0

    last_tick = 0
    ms = start
    out = []
    for tick, _, kind, data in raw:
        if kind == 'end':
            continue
        ms += span(tick - last_tick)
        last_tick = tick
        if kind == 'tempo':
            tempo = data
        else:
            out.append((ms, *data))
    end_tick = max([r[0] for r in raw] + [last_tick])
    return out, ms + span(end_tick - last_tick), tempo


def read_events(path):
    """Return events [(ms, status, d1, d2)] sorted by time (stable).
    Format 0 (one track) and 1 (simultaneous tracks, sharing the tempo changes) are merged;
    the tracks of format 2 (independent sequences, each with its own tempo) are played one after the other.
    Timing in ticks per quarter note or SMPTE (frames per second)."""
    b = open(path, 'rb').read()
    if b[:4] != b'MThd':
        raise ValueError('not a MIDI file')
    hl = struct.unpack('>I', b[4:8])[0]
    fmt, ntr, div = struct.unpack('>HHH', b[8:14])
    if div & 0x8000:
        # SMPTE timing: frames per second (negative high byte; 29 means 29.97) and ticks per frame
        fps = 256 - (div >> 8)
        if fps == 29:
            fps = 29.97
        div = 1000.0 / (fps * (div & 0xFF or 1))
    elif div == 0:
        raise ValueError('not a MIDI file (0 ticks per quarter note)')
    i = 8 + hl
    tracks = []
    order = 0
    for _ in range(ntr):
        if b[i:i + 4] != b'MTrk':
            break
        ln = struct.unpack('>I', b[i + 4:i + 8])[0]
        j = i + 8
        end = min(j + ln, len(b))
        tick = 0
        run = None
        raw = []
        tracks.append(raw)
        while j < end:
            dt, j = _vlq(b, j)
            tick += dt
            st = b[j]
            if st == 0xFF:
                typ = b[j + 1]
                l, k = _vlq(b, j + 2)
                data = b[k:k + l]
                j = k + l
                if typ == 0x51:
                    raw.append((tick, order, 'tempo', int.from_bytes(data, 'big')))
                    order += 1
                elif typ == 0x2F:
                    raw.append((tick, order, 'end', None))
                    order += 1
                continue
            if st in (0xF0, 0xF7):
                l, k = _vlq(b, j + 1)
                j = k + l
                continue
            if st & 0x80:
                run = st
                j += 1
            elif run is None:
                j += 1  # data byte without a status: skipped
                continue
            else:
                st = run
            n = 1 if (st & 0xF0) in (0xC0, 0xD0) else 2
            d = b[j:j + n]
            j += n
            if len(d) < n:
                break
            raw.append((tick, order, 'ev', (st, d[0], d[1] if n == 2 else 0)))
            order += 1
        i += 8 + ln
    if fmt != 2:
        return _to_ms([r for raw in tracks for r in raw], div)[0]
    # Format 2: a track without a tempo of its own keeps the tempo of the track before it
    # (the Bol Processor wrote files whose first track only set the tempo)
    out = []
    start = 0.0
    tempo = 500000
    for raw in tracks:
        events, start, tempo = _to_ms(raw, div, start, tempo)
        out.extend(events)
    return out


def notes_and_controls(events):
    """Pair NoteOn/NoteOff. Return notes [(on_ms, off_ms, chan, key, vel)]
    (chan 1-16) and controls [(ms, status, d1, d2)]."""
    notes = []
    ctrl = []
    active = {}
    for ms, st, d1, d2 in events:
        typ = st & 0xF0
        ch = (st & 0x0F) + 1
        if typ == 0x90 and d2 > 0:
            k = (ch, d1)
            if k in active:
                on, vel = active.pop(k)
                notes.append((on, ms, ch, d1, vel))
            active[k] = (ms, d2)
        elif typ == 0x80 or (typ == 0x90 and d2 == 0):
            k = (ch, d1)
            if k in active:
                on, vel = active.pop(k)
                notes.append((on, ms, ch, d1, vel))
        else:
            ctrl.append((ms, st, d1, d2))
    for (ch, key), (on, vel) in active.items():
        notes.append((on, on, ch, key, vel))
    notes.sort(key=lambda n: (n[0], n[3], n[2]))
    return notes, ctrl


def switches(ctrl):
    """Switch events (controllers 64-69, the only ones the console accepts in _switchon()
    and _switchoff()) that change state, ignoring the resets sent by the console.
    Returns [(ms, chan, ctl, on)]. Controllers 70-95 are written by controls.py."""
    state = {}
    out = []
    for ms, st, d1, d2 in ctrl:
        if st & 0xF0 == 0xB0 and 64 <= d1 <= 69:
            ch = (st & 0x0F) + 1
            on = d2 >= 64
            if state.get((ch, d1), False) != on:
                state[(ch, d1)] = on
                out.append((ms, ch, d1, on))
    return out


def pedal_intervals(sw):
    """Intervals [(down, up)] of the sustain pedal (controller 64) of each channel:
    {chan: [...]}. A pedal not released has up = infinity."""
    out = {}
    down = {}
    for t, ch, ctl, on in sorted(sw, key=lambda x: x[0]):
        if ctl != 64:
            continue
        if on and ch not in down:
            down[ch] = t
        elif not on and ch in down:
            out.setdefault(ch, []).append((down.pop(ch), t))
    for ch, t in down.items():
        out.setdefault(ch, []).append((t, float('inf')))
    return out


def pedal_at(intervals, t):
    """The interval of the sustain pedal held at date t, or None."""
    for a, b in intervals:
        if a <= t <= b:
            return a, b
        if a > t:
            break
    return None


def sounding_ends(notes, sw):
    """Ends of the sound of notes: a note released while the sustain pedal is held sounds
    until the pedal is released (the end of the last note if it never is)."""
    iv = pedal_intervals(sw)
    last = max(n[1] for n in notes) if notes else 0.0
    out = []
    for on, off, ch, key, vel in notes:
        p = pedal_at(iv.get(ch, []), off)
        out.append(off if p is None else min(p[1], max(last, off)))
    return out


def load(path):
    n, c = notes_and_controls(read_events(path))
    return n, switches(c)


if __name__ == '__main__':
    import sys
    n, s = load(sys.argv[1])
    for x in n:
        print('N', round(x[0]), round(x[1]), x[2], x[3], x[4])
    for x in s:
        print('S', round(x[0]), x[1], x[2], x[3])
