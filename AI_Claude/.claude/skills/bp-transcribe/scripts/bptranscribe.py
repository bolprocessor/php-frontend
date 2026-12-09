"""Transcribe a MIDI file, or a recording of solo piano, to a Bol Processor data project,
check it with the console, and report. Part of the AI agent package (skill bp-transcribe).

Usage:
  python3 bptranscribe.py INPUT --name NAME [--out DIR] [--performance] [--exact]
  python3 bptranscribe.py INPUT --name NAME --score FILE [--performance] [--exact]
  python3 bptranscribe.py --setup-audio
  python3 bptranscribe.py --compare A.mid B.mid

INPUT: a MIDI file (.mid, .midi), or an audio file (.wav .mp3 .ogg .flac .m4a .aiff), which
needs the audio tools installed once with --setup-audio.

Writes -da.NAME and -se.NAME in DIR (default: ctests of the installation), never
overwriting a file. With --score FILE (used by the interface's "Import MIDI file"), writes
only the score in FILE, starting with _mm(60) since its tempos assume a metronome of 60. Intermediate files go to temp_bolprocessor/AI_tests/transcribe_NAME/.

Two methods:
  exact        for MIDI files made from scores (e.g. by the Bol Processor, a notation
               program): one or a few tempos, notes on simple fractions of the beat.
               A single melodic line is also read as a nested structure such as
               {5, A B {3, A B {3, A B C D} C D} C D} (nested.py), and a piece of one
               channel as phrases of that kind separated by rests (phrases.py), kept if
               as faithful.
  performance  for human playing (keyboard, audio recording): the score follows the beats
               found in the music, a tempo every 2 beats.
               The best beats are tried again with more structure: notes released
               under the sustain pedal end at the next onset (the sound is the same),
               onsets on a regular division of each beat, and for recordings velocities
               averaged over groups of notes (--vel-tol N: within +/- N, default 8 for
               audio, 0 otherwise); kept when as faithful. --no-structure skips it.
Without option, the exact method is tried first and the performance method if the exact one
fails or reproduces less than 90 % of the onsets within 30 ms. --performance or --exact force one.
The performance method tries several beat periods (and the beats of the recording for audio)
and keeps the score whose replay is the most faithful.

Controllers (pitch bend, pressure, modulation, volume, panoramic, program changes and the
other controllers) are written with the tools of controls.py; the musical structures are
read only when they change nothing after the first note (values before every line).

The result is played by the console (MIDI file, 10 ms quantization) and compared with the
input: notes paired by key, differences of onsets and ends, velocities, pedal, controllers.
Exit code 0 when a project was written, 1 when no transcription was found, 2 for usage
errors, 3 when something must be installed (the message says what).
Needs only Python 3; numpy, if installed, makes the search for tempos faster.
"""
import sys
import os
import json
import time
import shutil
import hashlib
import subprocess
import collections
import urllib.request

HERE = os.path.dirname(os.path.abspath(__file__))
sys.path.insert(0, HERE)
sys.dont_write_bytecode = True  # no __pycache__ in the package folder

AUDIO_EXT = ('.wav', '.mp3', '.ogg', '.flac', '.m4a', '.aiff', '.aif')
MODEL_URL = 'https://zenodo.org/record/4034264/files/CRNN_note_F1%3D0.9677_pedal_F1%3D0.9186.pth?download=1'
MODEL_MD5 = '22b961b77c1878239fec963362097045'
MODEL_SIZE = 171966578


STRUCTURED = 'performance (structured)'


def die(msg, code=2):
    print('bptranscribe: ' + msg, file=sys.stderr)
    sys.exit(code)


def find_root():
    d = HERE
    while True:
        if os.path.isfile(os.path.join(d, 'php', '_basic_tasks.php')):
            return d
        up = os.path.dirname(d)
        if up == d:
            die('cannot find the Bol Processor installation (folder containing php/_basic_tasks.php)')
        d = up


def package_dir():
    """AI_Claude: the folder above .claude."""
    d = HERE
    while os.path.basename(d) != '.claude':
        up = os.path.dirname(d)
        if up == d:
            return os.path.dirname(os.path.dirname(HERE))
        d = up
    return os.path.dirname(d)


def console(root):
    for b in ('bp', 'bp3', 'bp.exe'):
        p = os.path.join(root, b)
        if os.path.isfile(p):
            return p
    die('console not found in %s (bp, bp3 or bp.exe): install or compile it with the interface' % root, 3)


def audio_env():
    """(python of the audio environment, model path)."""
    env = os.path.join(package_dir(), '.transcribe')
    for py in (os.path.join(env, 'venv', 'bin', 'python'), os.path.join(env, 'venv', 'Scripts', 'python.exe')):
        if os.path.isfile(py):
            return py, os.path.join(env, 'note_pedal.pth'), env
    return None, os.path.join(env, 'note_pedal.pth'), env


def md5(path):
    h = hashlib.md5()
    with open(path, 'rb') as f:
        for block in iter(lambda: f.read(1 << 20), b''):
            h.update(block)
    return h.hexdigest()


def setup_audio():
    py, model, env = audio_env()
    os.makedirs(env, exist_ok=True)
    if py is None:
        print('Creating the audio environment in %s ...' % env, flush=True)
        subprocess.run([sys.executable, '-m', 'venv', os.path.join(env, 'venv')], check=True)
        py, model, env = audio_env()
        if py is None:
            die('the virtual environment could not be created', 3)
    print('Installing numpy, torch, librosa and piano_transcription_inference (about 1 GB) ...', flush=True)
    r = subprocess.run([py, '-m', 'pip', 'install', '--upgrade', 'pip'])
    r = subprocess.run([py, '-m', 'pip', 'install', 'numpy<2', 'torch', 'librosa', 'piano_transcription_inference'])
    if r.returncode:
        die('installation failed (see the messages above)', 3)
    if not (os.path.isfile(model) and os.path.getsize(model) == MODEL_SIZE and md5(model) == MODEL_MD5):
        print('Downloading the transcription model (172 MB, Zenodo record 4034264) ...', flush=True)
        tmp = model + '.part'
        urllib.request.urlretrieve(MODEL_URL, tmp)
        if md5(tmp) != MODEL_MD5:
            os.remove(tmp)
            die('the model downloaded is not the expected file (checksum differs)', 3)
        os.replace(tmp, model)
    r = subprocess.run([py, '-c', 'import numpy, torch, librosa, piano_transcription_inference; print("ok")'],
                       capture_output=True, text=True)
    if 'ok' not in r.stdout:
        die('the audio tools do not load:\n' + r.stderr[-2000:], 3)
    print('Audio tools ready.')


# ---------------------------------------------------------------- comparison

def aligned(path):
    from midiread import load
    n, s = load(path)
    if not n:
        return [], []
    t0 = min(x[0] for x in n)
    return ([(a - t0, b - t0, ch, k, v) for a, b, ch, k, v in n],
            [(t - t0, ch, c, o) for t, ch, c, o in s])


def aligned_controls(path):
    """Changes of controllers (controls.from_events()), times from the first note, and the
    number of polyphonic pressure messages."""
    from midiread import read_events, notes_and_controls
    import controls
    n, c = notes_and_controls(read_events(path))
    if not n:
        return [], 0
    t0 = min(x[0] for x in n)
    ev, poly = controls.from_events(c, n)
    return [(t - t0, ch, k, v) for t, ch, k, v in ev], poly


def compare(a_path, b_path):
    a, sa = aligned(a_path)
    b, sb = aligned(b_path)
    ga = collections.defaultdict(list)
    gb = collections.defaultdict(list)
    for x in a:
        ga[x[2], x[3]].append(x)
    for x in b:
        gb[x[2], x[3]].append(x)
    pairs = []
    unpaired = 0
    for k in set(ga) | set(gb):
        xa, xb = sorted(ga[k]), sorted(gb[k])
        if len(xa) == len(xb):
            pairs += list(zip(xa, xb))
            continue
        used = set()
        for x in xa:
            j = min((j for j in range(len(xb)) if j not in used), key=lambda j: abs(xb[j][0] - x[0]), default=None)
            if j is None or abs(xb[j][0] - x[0]) > 100:
                unpaired += 1
                continue
            used.add(j)
            pairs.append((x, xb[j]))
        unpaired += len(xb) - len(used)
    r = {'notes_in': len(a), 'notes_out': len(b), 'unpaired': unpaired,
         'velocity_differs': sum(1 for x, y in pairs if x[4] != y[4]),
         'pedal_in': len(sa), 'pedal_out': len(sb)}
    # controllers: each change of the input found in the replay (same channel, kind and
    # value) within 30 ms
    ca, r['poly'] = aligned_controls(a_path)
    cb, _ = aligned_controls(b_path)
    pool = collections.defaultdict(list)
    for e in cb:
        pool[e[1:]].append(e[0])
    found = 0
    for e in ca:
        dates = pool[e[1:]]
        j = min(range(len(dates)), key=lambda j: abs(dates[j] - e[0]), default=None)
        if j is not None and abs(dates[j] - e[0]) <= 30:
            found += 1
            dates.pop(j)
    r['controls_in'], r['controls_out'] = len(ca), len(cb)
    r['controls_30'] = 100.0 * found / len(ca) if ca else 100.0
    for name, k in (('onsets', 0), ('ends', 1)):
        d = sorted(abs(x[k] - y[k]) for x, y in pairs)
        r[name + '_30'] = 100.0 * sum(v <= 30 for v in d) / len(d) if d else 0.0
        r[name + '_max'] = d[-1] if d else 0.0
    # ends of the sound: a note released under the sustain pedal sounds until the pedal is
    # released, so its NoteOff may move freely while the pedal is held
    if sa or sb:
        from midiread import sounding_ends
        ea = dict(zip(a, sounding_ends(a, sa)))
        eb = dict(zip(b, sounding_ends(b, sb)))
        d = [abs(ea[x] - eb[y]) for x, y in pairs]
        r['sound_30'] = 100.0 * sum(v <= 30 for v in d) / len(d) if d else 0.0
    r['vel_mae'] = sum(abs(x[4] - y[4]) for x, y in pairs) / len(pairs) if pairs else 0.0
    return r


def describe(r):
    text = ('notes: %d in the input, %d in the replay, %d not paired, %d with another velocity\n'
            'onsets within 30 ms: %.1f %% (largest difference %.0f ms)\n'
            'note ends within 30 ms: %.1f %% (largest difference %.0f ms)\n'
            'pedal changes: %d in the input, %d in the replay' % (
                r['notes_in'], r['notes_out'], r['unpaired'], r['velocity_differs'],
                r['onsets_30'], r['onsets_max'], r['ends_30'], r['ends_max'], r['pedal_in'], r['pedal_out']))
    if 'sound_30' in r:
        text += '\nends of the sound (notes held by the sustain pedal) within 30 ms: %.1f %%' % r['sound_30']
    if r['velocity_differs']:
        text += '\nvelocities: mean difference %.1f' % r['vel_mae']
    if r.get('controls_in') or r.get('controls_out'):
        text += '\ncontroller changes: %d in the input, %d in the replay, %.1f %% of the input within 30 ms' % (
            r['controls_in'], r['controls_out'], r['controls_30'])
    if r.get('poly'):
        text += '\npolyphonic pressure: %d messages not imported (the Bol Processor has no tool for it)' % r['poly']
    return text


# ---------------------------------------------------------------- files

def settings_model(root):
    for d in ('ctests', 'ctests_git'):
        p = os.path.join(root, d, '-se.robot_dance')
        if os.path.isfile(p):
            return p
    die('no model of settings file found (-se.robot_dance in ctests)', 3)


def write_settings(root, path, name):
    d = json.load(open(settings_model(root), encoding='utf-8'))
    values = {'Pclock': '1', 'Qclock': '1', 'NoteConvention': '0', 'ShowPianoRoll': '1',
              'ShowObjectGraph': '0', 'Seed': '1', 'Improvize': '0', 'Quantize': '1',
              'Quantization': '10', 'MaxConsoleTime': '600'}
    for k, v in values.items():
        if k in d and isinstance(d[k], dict):
            d[k]['value'] = v
    d['header'] = "// Bol Processor BP3\n// Settings file saved as '%s'. Date: %s" % (
        name, time.strftime('%Y-%m-%d %H:%M:%S'))
    with open(path, 'w', encoding='utf-8', newline='\n') as f:
        json.dump(d, f, indent=4, ensure_ascii=False)


def score_lines(text):
    """One line per top-level expression, the tools before it (_tempo(), _vel()) staying with it."""
    lines = []
    cur = ''
    depth = 0
    closed = False
    for i, c in enumerate(text):
        if depth == 0 and closed and c in '{_':  # an expression, or the tools before it
            lines.append(cur.strip())
            cur = ''
            closed = False
        cur += c
        if c == '{':
            depth += 1
        elif c == '}':
            depth -= 1
            closed = depth == 0
    if cur.strip():
        lines.append(cur.strip())
    return lines


def write_data(path, se_name, name, source, method, text):
    head = ['// Bol Processor BP3',
            '// Data saved as "%s". Date: %s' % (name, time.strftime('%Y-%m-%d %H:%M:%S')),
            '// Transcribed from %s by the AI agent (skill bp-transcribe), %s method%s.' % (
                source, method.split(': ')[0], ': ' + method.split(': ', 1)[1] if ': ' in method else ''),
            '// Settings: quantization 10 ms, metronome 60 (tempos are in the score).',
            '', se_name, '']
    with open(path, 'w', encoding='utf-8', newline='\n') as f:
        # items separated by a blank line (speeds.py) are played one after the other, each
        # with its own resolution
        body = []
        for item in text.split('\n\n'):
            if body:
                body.append('')
            body += score_lines(item)
        f.write('\n'.join(head + body) + '\n')


def play(root, bp, da, se, mid):
    if os.path.exists(mid):
        os.remove(mid)
    log = open(mid + '.log', 'w')
    try:
        subprocess.run([bp, 'play', '-da', da, '-se', se, '--english', '--seed', '1', '--midiout', mid],
                       cwd=os.path.join(root, 'php'), stdout=log, stderr=subprocess.STDOUT, timeout=900)
    except subprocess.TimeoutExpired:
        return False
    return os.path.isfile(mid) and os.path.getsize(mid) > 0


def log_tail(path, n=12):
    """Error lines of a console log (those starting with '=>'), else its last lines."""
    try:
        lines = [l.rstrip() for l in open(path, encoding='utf-8', errors='replace') if l.strip()]
    except OSError as e:
        return '    (cannot read the log: %s)' % e
    if not lines:
        return '    (the log is empty: the console did not start or printed nothing)'
    errors = [l for l in lines if l.lstrip().startswith('=>')]
    return '\n'.join('    ' + l for l in (errors or lines)[-n:])


# ---------------------------------------------------------------- main

def main():
    args = sys.argv[1:]
    if not args or args[0] in ('-h', '--help'):
        print(__doc__)
        return
    if args[0] == '--setup-audio':
        setup_audio()
        return
    if args[0] == '--compare':
        if len(args) != 3:
            die('usage: bptranscribe.py --compare A.mid B.mid')
        print(describe(compare(args[1], args[2])))
        return
    import midi2bp
    import nested
    import phrases
    import speeds
    import perf2bp
    import controls
    from midiread import read_events, notes_and_controls, switches

    src = args[0]
    if not os.path.isfile(src):
        die('file not found: ' + src)
    if '--name' not in args:
        die('give the name of the project with --name NAME')
    name = args[args.index('--name') + 1]
    if name.startswith('-da.'):
        name = name[4:]
    root = find_root()
    bp = console(root)
    out = args[args.index('--out') + 1] if '--out' in args else None
    if out is None:
        out = os.path.join(root, 'ctests')
        if not os.path.isdir(out):
            out = os.path.join(root, 'ctests_git')
    da_name, se_name = '-da.' + name, '-se.' + name
    score_file = args[args.index('--score') + 1] if '--score' in args else None
    for f in (da_name, se_name):
        if score_file is None and os.path.exists(os.path.join(out, f)):
            die('%s already exists in %s: choose another name' % (f, out))
    work = os.path.join(root, 'temp_bolprocessor', 'AI_tests', 'transcribe_' + name)
    os.makedirs(work, exist_ok=True)
    se_work = os.path.join(work, se_name)
    write_settings(root, se_work, se_name)

    method = 'exact'
    if '--performance' in args:
        method = 'performance'
    audio_beats = None
    ext = os.path.splitext(src)[1].lower()
    if ext in AUDIO_EXT:
        py, model, env = audio_env()
        if py is None or not os.path.isfile(model):
            die('the audio tools are not installed: run "bptranscribe.py --setup-audio" once '
                '(about 1 GB, a few minutes)', 3)
        mid = os.path.join(work, 'transcribed.mid')
        print('Transcribing the audio to MIDI (a few minutes) ...', flush=True)
        r = subprocess.run([py, os.path.join(HERE, 'audio2midi.py'), src, mid, model], capture_output=True, text=True)
        if r.returncode or not os.path.isfile(mid):
            die('audio transcription failed:\n' + r.stderr[-2000:], 1)
        beats = os.path.join(work, 'beats.json')
        r = subprocess.run([py, os.path.join(HERE, 'beats.py'), src, beats], capture_output=True, text=True)
        if r.returncode == 0 and os.path.isfile(beats):
            audio_beats = [b * 1000.0 for b in json.load(open(beats))]
        source = 'the recording "%s"' % os.path.basename(src)
        method = 'performance'
        if '--exact' in args:
            method = 'exact'
    elif ext in ('.mid', '.midi'):
        mid = src
        source = 'the MIDI file "%s"' % os.path.basename(src)
    else:
        die('not a MIDI or audio file: ' + src)

    notes, ctrl = notes_and_controls(read_events(mid))
    sw = switches(ctrl)
    if not notes:
        die('no notes in ' + mid, 1)
    cevents, poly = controls.from_events(ctrl, notes)
    tl = controls.Timeline(cevents, notes, min(n[0] for n in notes))
    midi2bp.use_controls(tl)
    print('Input: %d notes, %.0f s, %d pedal changes%s' % (
        len(notes), (max(n[1] for n in notes) - min(n[0] for n in notes)) / 1000.0, len(sw),
        ', %d controller changes' % len(cevents) if cevents else ''), flush=True)

    def with_controls(meth, text):
        """Scripts before the score; for the single-line writers, the values of the
        controllers before every line (they change nothing after the first note)."""
        if tl.empty():
            return text
        if meth in ('nested', 'phrases', 'speeds'):
            tools = tl.setup_tools(notes[0][2])
            if tools:
                text = '\n'.join(tools + ' ' + l if l.strip() else l for l in text.split('\n'))
        head = tl.head()
        return head + ' ' + text if head else text

    tries = []  # (result, method, text)
    perf_beats = {}  # index of a try of the performance method: its beats
    # velocities averaged over groups within +/- vtol: by default for recordings, whose
    # velocities are estimates of the transcription model
    vtol = 8 if ext in AUDIO_EXT else 0
    if '--vel-tol' in args:
        vtol = int(args[args.index('--vel-tol') + 1])
    failed = []  # the log of the first failure is shown once

    details = {}  # data file of a try: what its method did (structured versions)

    def attempt(label, meth, text, detail=''):
        if not text:
            print('  %s: no transcription' % label, flush=True)
            return
        text = with_controls(meth, text)
        k = len(tries)
        da = os.path.join(work, '%s.%d' % (da_name, k))
        write_data(da, se_name, da_name, source, meth + (': ' + detail if detail else ''), text)
        details[da] = detail
        rep = os.path.join(work, 'replay.%d.mid' % k)
        if not play(root, bp, da, se_work, rep):
            print('  %s: the console produced nothing (see %s.log)' % (label, rep), flush=True)
            if not failed:
                failed.append(1)
                print(log_tail(rep + '.log'), flush=True)
            return
        r = compare(mid, rep)
        print('  %s: onsets within 30 ms %.1f %%, %d notes not paired' % (label, r['onsets_30'], r['unpaired']), flush=True)
        if meth == 'speeds' and r['ends_30'] < 80:
            # runs with one articulation for all notes, while the notes of the input have
            # various durations: a performance, which the other methods write better
            print('  (not kept: note ends within 30 ms %.1f %%)' % r['ends_30'], flush=True)
            return
        tries.append((r, meth, da, rep))

    if method == 'exact' and '--exact' not in args:
        # A performance is recognised at once: notes meant to sound together are spread by
        # a few milliseconds, while a MIDI file made from a score starts them at the same
        # millisecond (92 to 100 % of notes less than 40 ms apart in scores of the examples,
        # 47 % in a recording of La Campanella transcribed by the model)
        ons = sorted(n[0] for n in notes)
        close = [b - a for a, b in zip(ons, ons[1:]) if b - a < 40]
        if len(close) >= 10 and sum(d <= 2 for d in close) < 0.8 * len(close):
            print('Notes played together are spread in time: played by a person', flush=True)
            method = 'performance'
    if (method == 'exact' or ext not in AUDIO_EXT and '--performance' not in args) and not sw \
            and tl.only_setup():
        # musical structures (nested.py, phrases.py, speeds.py), which write no pedal nor
        # changes of controllers after the first note: also
        # when notes are spread in time, since several voices at different speeds (as in
        # -gr.Visser.Shapes) give onsets a few ms apart too
        print('Musical structures ...', flush=True)
        nest = nested.transcribe_nested(notes)
        if nest:
            attempt('nested structure', 'nested', nest)
        else:
            phr = phrases.transcribe_phrases(notes)
            if phr:
                attempt('phrases with nested structures', 'phrases', phr)
            spd = speeds.transcribe_speeds(notes)
            if spd:
                attempt('runs at several speeds', 'speeds', spd)
    if method == 'exact':
        print('Exact method ...', flush=True)
        attempt('exact', 'exact', midi2bp.transcribe(mid, 15.0))
    # a musical structure with one articulation for all notes may give poor note ends (a
    # performance read as runs, speeds.py): it doesn't stop the search for a better version
    excellent = lambda: any(t[0]['onsets_30'] >= 95 and t[0]['unpaired'] == 0  # noqa: E731
                            and (t[1] not in ('nested', 'phrases', 'speeds') or t[0]['ends_30'] >= 90) for t in tries)
    good = lambda: tries and max(t[0]['onsets_30'] for t in tries) >= 90 and min(t[0]['unpaired'] for t in tries) == 0
    if (method == 'performance' or not good()) and '--exact' not in args:
        print('Performance method ...', flush=True)
        if audio_beats:
            k = len(tries)
            attempt('beats of the recording', 'performance', perf2bp.transcribe_performance(notes, sw, audio_beats))
            if len(tries) > k:
                perf_beats[k] = audio_beats
        # the result depends much on the exact period: each candidate and its neighbours
        periods = []
        for P in perf2bp.candidate_beat_periods(notes):
            for f in (1.0, 0.95, 1.05):
                Q = P * f
                if all(abs(Q / R - 1) > 0.02 for R in periods):
                    periods.append(Q)
        for P in periods:
            if excellent():
                break
            b = perf2bp.beats_from_onsets(notes, P)
            k = len(tries)
            attempt('beats of about %.0f ms' % P, 'performance',
                    perf2bp.transcribe_performance(notes, sw, b))
            if len(tries) > k:
                perf_beats[k] = b
        perf = list(perf_beats)
        if perf and '--no-structure' not in args:
            # the best beats again, written with more structure: notes released under the
            # sustain pedal end at the next onset (the sound is the same), onsets on a regular
            # division of their beat, velocities averaged over groups (recordings)
            # (the best beats and those of the recording). Regular divisions sometimes make the
            # console's dates drift by 20 to 30 ms over a long piece: then tried without them.
            best_k = max(perf, key=lambda k: tries[k][0]['onsets_30'])
            for k in [best_k] + [k for k in perf if perf_beats[k] is audio_beats and k != best_k]:
                for regular in (1, 0):
                    attempt('beats %s, with more structure%s' % (
                        'of the recording' if perf_beats[k] is audio_beats else 'of try %d' % k,
                        '' if regular else ' (onsets not regularised)'),
                        STRUCTURED, perf2bp.transcribe_performance(notes, sw, perf_beats[k], free=1,
                                                                   regular=regular, vtol=vtol),
                        'notes released under the sustain pedal end at the next onset; '
                        + ('onsets on a regular division of each beat' if regular else
                           'onsets where they were played (regular divisions of the beat were less faithful)')
                        + ('; velocities averaged over groups within +/- %d' % vtol if vtol else
                           '; every velocity kept'))
                    if tries and tries[-1][1] == STRUCTURED and tries[-1][0]['onsets_30'] >= tries[k][0]['onsets_30'] - 1:
                        break
    if not tries:
        die('no transcription found', 1)
    # note ends: those of the sound when the sustain pedal is used
    best = max((t for t in tries if t[1] != STRUCTURED) or tries,
               key=lambda t: (t[0]['onsets_30'] - 100.0 * t[0]['unpaired'] / max(1, t[0]['notes_in']),
                              t[0].get('sound_30', t[0]['ends_30'])))
    # a musical structure (a single nested line, nested.py; phrases of nested structures, phrases.py;
    # runs at several speeds, speeds.py) is the musical form of the notes: kept whenever it is as
    # faithful as the best
    for t in tries:
        if t[1] in ('nested', 'phrases', 'speeds') and t[0]['unpaired'] == 0 and t[0]['onsets_30'] >= best[0]['onsets_30'] \
                and t[0]['ends_30'] >= best[0]['ends_30'] - 2:
            best = t
    # the structured version of a performance (pedal-free ends, regular divisions, velocities by
    # groups): kept when as faithful (onsets within 1 %, sound ends within 2 %); among several, the
    # best onsets and sound ends together
    ref = best
    snd = lambda t: t[0].get('sound_30', t[0]['ends_30'])  # noqa: E731
    ok = [t for t in tries if t[1] == STRUCTURED and t[0]['unpaired'] <= ref[0]['unpaired']
          and t[0]['onsets_30'] >= ref[0]['onsets_30'] - 1 and snd(t) >= snd(ref) - 2]
    if ok:
        best = max(ok, key=lambda t: t[0]['onsets_30'] + snd(t))
    r, meth, da, rep = best
    if score_file is not None:
        lines = [l for l in open(da, encoding='utf-8').read().splitlines()
                 if not l.startswith('//') and not l.startswith('-')]
        while lines and not lines[0].strip():
            lines.pop(0)
        while lines and not lines[-1].strip():
            lines.pop()
        # the first line of each item (items are separated by a blank line)
        for i, l in enumerate(lines):
            if l.strip() and (i == 0 or not lines[i - 1].strip()) and not l.startswith('_mm('):
                lines[i] = '_mm(60) ' + l
        with open(score_file, 'w', encoding='utf-8') as f:
            f.write('\n'.join(lines) + '\n')
        items = sum(1 for i, l in enumerate(lines) if l.strip() and (i == 0 or not lines[i - 1].strip()))
        print('Score written in %s (%s method, %d lines%s, %d tempo marks, %d _vel())' % (
            score_file, meth, sum(1 for l in lines if l.strip()), '' if items < 2 else ' in %d items' % items,
            sum(l.count('_tempo(') for l in lines), sum(l.count('_vel(') for l in lines)))
        if details.get(da):
            print('Structure: ' + details[da])
        print('Replay by the console compared with the input:')
        print(describe(r))
        return
    shutil.copyfile(se_work, os.path.join(out, se_name))
    text = open(da, encoding='utf-8').read()
    with open(os.path.join(out, da_name), 'w', encoding='utf-8') as f:
        f.write(text)
    nlines = sum(1 for l in text.splitlines() if l and not l.startswith('//') and not l.startswith('-'))
    print('\nWritten: %s and %s in %s (%s method, %d lines of score, %d tempo marks, %d _vel())' % (
        da_name, se_name, out, meth, nlines, text.count('_tempo('), text.count('_vel(')))
    if details.get(da):
        print('Structure: ' + details[da])
    print('Replay by the console compared with the input:')
    print(describe(r))
    print('Files of the test: %s' % work)


if __name__ == '__main__':
    main()
