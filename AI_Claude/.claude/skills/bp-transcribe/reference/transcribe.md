# Transcription: methods, results, limits

## Scripts

| File | Role |
|---|---|
| `bptranscribe.py` | the command to run: input → project, test, report; `--setup-audio`; `--compare A.mid B.mid` |
| `midi2bp.py` | exact method (MIDI files made from scores) |
| `perf2bp.py` | performance method (human playing), beat tracking from MIDI onsets |
| `midiread.py` | reading MIDI files (notes, velocities, pedal and other switches) |
| `audio2midi.py`, `beats.py` | audio → MIDI (model of Kong et al., ByteDance) and beats (librosa), run with the Python of `AI_Claude/.transcribe/venv` |

Python 3 only; numpy, if installed, makes the search for tempos faster. The interface's **Import MIDI file** (data page, `php/_midi_import.php`) runs `bptranscribe.py --score FILE`, which writes only the score, starting with `_mm(60)` since its tempos assume a metronome of 60, and adds it on top of the data. Without `--performance` or `--exact`, a MIDI file whose notes played together are spread in time (less than 80 % of notes less than 40 ms apart starting within 2 ms) is taken for a performance at once.

Intermediate files: `../temp_bolprocessor/AI_tests/transcribe_NAME/` (the MIDI transcribed from audio, the beats, each try `-da.NAME.N` and its replay `replay.N.mid` with the console's log).

## Exact method (`midi2bp.py`)

For MIDI files made from scores (by the Bol Processor, a notation program, a sequencer), whose dates are exact up to a few milliseconds.

- Chords: notes of a channel starting and ending together with the same velocity.
- Beat: the period (250 to 1500 ms) for which every onset is a simple fraction of the beat (denominators 1, 2, 3, 4, 6, 8, 12, 16, 24, 32, 5, 10, 20) within 15 ms; the tempo is the simplest fraction fitting all onsets within 10 ms.
- Voices: each chord goes to a free voice, the closest in pitch; overlaps are read as `_legato(20)`.
- Fields `{D, voice1, voice2...}` cut in bars of 2, 3, 4, 6, 8 or 12 beats, notes tied across bar lines (`C4&` ... `&C4`).
- Tempo changes: segments of fixed tempo, each starting exactly on its first onset.
- `_vel()`, `_legato()`, `_chan()` where they change; pedal and other switches (`_switchon(64,1)`) in a line of their own.

Results on the AI datasets of bolprocessor.org (3300 samples of 1 to 5 measures): 80 % with every note, onset, end and pedal change within 30 ms. Complete pieces (score → MIDI → new score → MIDI): Watch What Happens 96 % of onsets within 30 ms, Hungarian Rhapsody 90 %, La Campanella 69 %, Beethoven's fugue 35 % (see Limits).

## Performance method (`perf2bp.py`)

For human playing: the tempo changes all the time (rubato), chords are spread, notes are not on a grid.

- Beats: from the recording (librosa) for audio; from the onsets of the notes otherwise (autocorrelation, then dynamic programming). The result depends much on the exact beat period, so the script tries several periods and keeps the one whose replay is the most faithful.
- Segments of 2 beats, each `_tempo(bpm/60) {2, ...}`: the metronome value makes the console reach the next segment where the performer does, the error being carried over (no drift).
- Notes starting within 35 ms and ending within 80 ms make a chord, each note keeping its velocity: `{1/2,_vel(46) D4,D5}`.
- Onsets on fractions of the beat up to 1/12, never finer than 40 ms (finer durations made the console shift the following notes).

Result for La Campanella played live (6 minutes, 5164 notes, 510 pedal changes): all notes and velocities, 97 % of onsets within 30 ms, 80 % of note ends, 506 pedal changes of 510. The score has a tempo mark every two beats: it reproduces the performance, it is not an edited score.

## Reading the report

- **notes not paired**: notes of the input without a note of the same key within 100 ms in the replay (or the reverse). 0 is expected; a few come from very short repeated notes (trills, notes under 25 ms).
- **onsets within 30 ms**: the console quantizes dates to 10 ms, each side, so 30 ms is "the same performance". Above 95 %: excellent; 85 to 95 %: good, a few passages displaced; below 70 %: the method didn't suit the music (try the other one with `--exact` or `--performance`, or tell the user).
- **note ends**: less important than onsets; long differences come from notes cut by the next strike of the same key, or held by the pedal.
- **velocity**: should be 0 differences.
- **pedal changes**: should be equal or nearly.

## Limits

- Long pieces with many tempos (e.g. Beethoven's fugue, 18 minutes, exact method): the console's dates drift by up to about 0.1 s at tempo changes, because of its rounding of durations in heavily compressed items; the notes are all right.
- Recordings: the transcription model hears piano only; it may miss notes in fast or loud passages, add notes from resonance or noise, and its quality drops with reverberation, other instruments or voices. Its velocities and pedal are estimates.
- Multi-channel MIDI files are kept on their channels (`_chan()`); program changes and other controllers are not transcribed.
- No measures, key or time signature are recovered from a performance; the bars of the exact method are chosen to cross as few notes as possible.
