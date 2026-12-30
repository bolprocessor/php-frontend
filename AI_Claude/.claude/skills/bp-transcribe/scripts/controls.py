"""MIDI controllers of a transcribed file, written with the tools of the Bol Processor.

Translated:
  pitch bend          _pitchbend(0..16383)
  channel pressure    _press(0..127)
  modulation (1, 33)  _mod(0..16383)
  volume (7)          _volume(0..127)
  panoramic (10)      _pan(0..127)
  program change      _script(MIDI set basic channel to C) _script(MIDI program P)
                      _script(MIDI set basic channel to 1)   (P = 1..128)
  other controllers   _script(MIDI controller #N = V channel C)
Switches (controllers 64 to 69, the pedals) are handled by midiread.switches().
Polyphonic pressure isn't written (the console has no tool for it, except the script
"MIDI decimal send", which the transcriber doesn't use): such messages are only counted.

The console attaches volume, panoramic, pitch bend, pressure and modulation to each note
(SendInitialControls() in MakeSound.c): when a note starts, it sends its own values if they
differ from those of its channel. These values belong to the field where they are written,
not to a channel. So:
- before each note, every field gets the values of its channel at the onset of the note,
  where they change, and all of them at its first note (state_at(), kinds);
- a rest sends only the values written right before it (since 2026-12-03; before, it sent
  all the values of its field), so rests get none, except in the field of the switches:
  the changes that fall between the onsets of a channel go there (between()), written
  before the rest that starts at their date;
- scripts carry their channel: those before the first note are written before the score
  (head()), the others in the field of rests;
- a value set before the first note, the same on every channel and never changed (e.g. the
  volume of a piano), is written once before the score (head()), and inherited by all.
Events after the end of the last note (e.g. the fade-out of the console) are ignored.
"""
import bisect

STREAM = ('volume', 'pan', 'pitchbend', 'press', 'mod')
DEFAULTS = {'volume': 64, 'pan': 64, 'pitchbend': 8192, 'press': 0, 'mod': 0}  # as the console starts
TOOL = {'volume': '_volume', 'pan': '_pan', 'pitchbend': '_pitchbend', 'press': '_press', 'mod': '_mod'}
EPS = 15.0  # ms: an event this close to an onset of its channel goes with the note


def from_events(ctrl, notes):
    """Control events [(ms, ch, kind, value)] from midiread.notes_and_controls() output,
    in date order, without repeated values; kind in STREAM, 'cc' (value (number, value))
    or 'prog' (value 0..127). Returns (events, number of polyphonic pressure messages)."""
    if not notes:
        return [], 0
    last = max(n[1] for n in notes)
    state = {}
    lsb = {}
    out = []
    poly = 0
    for ms, st, d1, d2 in ctrl:
        if ms > last + 0.5:
            continue
        typ, ch = st & 0xF0, (st & 0x0F) + 1
        if typ == 0xA0:
            poly += 1
            continue
        if typ == 0xE0:
            kind, val = 'pitchbend', d1 + 128 * d2
        elif typ == 0xD0:
            kind, val = 'press', d1
        elif typ == 0xC0:
            kind, val = 'prog', d1
        elif typ == 0xB0:
            if 64 <= d1 <= 69:
                continue  # switches
            if d1 == 1:
                lsb[ch] = 0  # a new MSB resets the LSB
                kind, val = 'mod', d2 * 128
            elif d1 == 33:
                msb = state.get((ch, 'mod'), 0) // 128
                lsb[ch] = d2
                kind, val = 'mod', msb * 128 + d2
            elif d1 == 7:
                kind, val = 'volume', d2
            elif d1 == 10:
                kind, val = 'pan', d2
            else:
                kind, val = 'cc', (d1, d2)
        else:
            continue
        key = (ch, kind if kind != 'cc' else ('cc', val[0]))
        old = state.get(key, DEFAULTS.get(kind))
        if kind != 'prog' and (old == val or kind == 'pitchbend' and abs(old - val) <= 1):
            continue  # unchanged (8191 is the centre of the pitch bend for some programs)
        state[key] = val
        out.append((ms, ch, kind, val))
    return out, poly


def script_text(ch, kind, val):
    if kind == 'prog':
        if ch == 1:
            return '_script(MIDI program %d)' % (val + 1)
        return ('_script(MIDI set basic channel to %d) _script(MIDI program %d) '
                '_script(MIDI set basic channel to 1)' % (ch, val + 1))
    return '_script(MIDI controller #%d = %d channel %d)' % (val[0], val[1], ch)


def tool_text(kind, val):
    return '%s(%d)' % (TOOL[kind], val)


class Timeline:
    def __init__(self, events, notes, shift=0.0):
        """events from from_events(), notes as midiread gives them; times are moved by
        -shift (the date of the first note, as the transcribers do)."""
        self.events = [(t - shift, ch, k, v) for t, ch, k, v in events]
        first = min(n[0] for n in notes) - shift if notes else 0.0
        self.first = first
        self.onsets = {}
        for n in notes:
            self.onsets.setdefault(n[2], []).append(n[0] - shift)
        for ch in self.onsets:
            self.onsets[ch].sort()
        # stream values of each channel: dates and values, for state_at()
        self.series = {}
        for t, ch, k, v in self.events:
            if k in STREAM:
                s = self.series.setdefault((ch, k), ([], []))
                s[0].append(t)
                s[1].append(v)
        # values set before the first note, the same on every channel, and never changed:
        # written once before the score
        self.global_values = {}
        chans = set(self.onsets)
        for k in STREAM:
            evs = [(t, ch, v) for t, ch, kk, v in self.events if kk == k]
            if not evs or any(t > first + EPS for t, ch, v in evs):
                continue
            last = {}
            for t, ch, v in evs:
                last[ch] = v
            vals = set(last.get(ch, DEFAULTS[k]) for ch in chans | set(last))
            if len(vals) == 1:
                self.global_values[k] = vals.pop()
                for key in [key for key in self.series if key[1] == k]:
                    del self.series[key]
        # kinds written before every object: those whose value is not always the default,
        # on every channel, since the values of a field reach the fields written after it,
        # whatever their channel (a panoramic set on channel 1 was sent on channel 2)
        self.kinds = [k for k in STREAM if any(key[1] == k for key in self.series)]
        self.kinds_of = {ch: set(self.kinds) for ch in set(self.onsets) | set(ch for ch, k in self.series)} \
            if self.kinds else {}

    def empty(self):
        return not self.events

    def state_at(self, ch, t):
        """{kind: value} of channel ch at date t (events up to EPS after t included)."""
        st = {}
        for k in STREAM:
            if k not in self.kinds_of.get(ch, ()):
                continue
            s = self.series.get((ch, k))
            v = DEFAULTS[k]
            if s:
                i = bisect.bisect_right(s[0], t + EPS)
                if i:
                    v = s[1][i - 1]
            st[k] = v
        return st

    def at_onset(self, ch, t):
        on = self.onsets.get(ch, [])
        i = bisect.bisect_left(on, t - EPS)
        return i < len(on) and on[i] <= t + EPS

    def head(self):
        """Scripts before the first note and values common to all channels, as text."""
        return ' '.join([script_text(ch, k, v) for t, ch, k, v in self.events
                         if k not in STREAM and t <= self.first + EPS]
                        + [tool_text(k, self.global_values[k]) for k in STREAM if k in self.global_values])

    def between(self, shift=0.0):
        """Events written in a field of rests: (t - shift, ch, 'tool', (script, values)),
        t relative to the first note. Stream values changing between the onsets of their
        channel (script '', values of the channel at t, written by tools_before()), and
        scripts after the first note (values None)."""
        out = []
        for t, ch, k, v in self.events:
            if k in STREAM:
                if t > self.first + EPS and not self.at_onset(ch, t):
                    out.append((t - shift, ch, 'tool', ('', self.state_at(ch, t))))
            elif t > self.first + EPS:
                out.append((t - shift, ch, 'tool', (script_text(ch, k, v), None)))
        return out

    def only_setup(self):
        """True if nothing changes after the first note: no stream value nor script."""
        return all(t <= self.first + EPS for t, ch, k, v in self.events)

    def setup_tools(self, ch):
        """Stream tools of channel ch at the first note (for single-line writers)."""
        st = self.state_at(ch, self.first)
        return ' '.join(tool_text(k, v) for k, v in st.items())


def tools_before(c_state, field_state):
    """Tools for an object (a note, or a rest of the field of the switches) whose channel has the values c_state, in a field
    whose current values are field_state (empty at the first object of the field: all values
    written). Updates field_state; returns text ending with a space, or ''."""
    out = ''
    for k, v in c_state.items():
        if field_state.get(k) != v:
            out += tool_text(k, v) + ' '
            field_state[k] = v
    return out
