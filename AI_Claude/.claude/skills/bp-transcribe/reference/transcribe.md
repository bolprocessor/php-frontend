# Transcription: methods, results, limits

## Scripts

| File | Role |
|---|---|
| `bptranscribe.py` | the command to run: input → project, test, report; `--setup-audio`; `--compare A.mid B.mid` |
| `midi2bp.py` | exact method (MIDI files made from scores) |
| `nested.py` | nested structures of a single melodic line, tried with the exact method |
| `phrases.py` | a piece of one channel as phrases of nested structures and rests, tried when `nested.py` finds nothing |
| `speeds.py` | a piece of one channel as runs, each at a speed of its own (`_tempo(7) C4 D4 E4 F4 _tempo(6) ...`), voices separated where several sound, tried when `nested.py` finds nothing |
| `perf2bp.py` | performance method (human playing), beat tracking from MIDI onsets |
| `midiread.py` | reading MIDI files (notes, velocities, pedals: switches 64 to 69) |
| `controls.py` | the other controllers: pitch bend, pressure, modulation, volume, panoramic, program changes, other controllers |
| `audio2midi.py`, `beats.py` | audio → MIDI (model of Kong et al., ByteDance) and beats (librosa), run with the Python of `AI_Claude/.transcribe/venv` |

Python 3 only; numpy, if installed, makes the search for tempos faster. The interface's **Import MIDI file** (data page, `php/_midi_import.php`) runs `bptranscribe.py --score FILE`, which writes only the score, starting with `_mm(60)` since its tempos assume a metronome of 60, and adds it on top of the data. Without `--performance` or `--exact`, a MIDI file whose notes played together are spread in time (less than 80 % of notes less than 40 ms apart starting within 2 ms) is taken for a performance at once.

Since 2026-12-29 the interface then **minimises** the score (`minimise_score()` in `php/_minimise.php`): rests whose durations the console can calculate become undetermined rests (`…` or `_rest`), with the same durations. The script itself does not, so a project written by the agent keeps explicit rests; the MINIMISE button of its data page adds a minimised version below each item. When changing an imported score, remember that adding or removing a note in a field changes its undetermined rests.

Intermediate files: `../temp_bolprocessor/AI_tests/transcribe_NAME/` (the MIDI transcribed from audio, the beats, each try `-da.NAME.N` and its replay `replay.N.mid` with the console's log).

## Exact method (`midi2bp.py`)

For MIDI files made from scores (by the Bol Processor, a notation program, a sequencer), whose dates are exact up to a few milliseconds.

- Chords: notes of a channel starting and ending together with the same velocity.
- Beat: the period (250 to 1500 ms) for which every onset is a simple fraction of the beat (denominators 1, 2, 3, 4, 6, 8, 12, 16, 24, 32, 5, 10, 20) within 15 ms; the tempo is the simplest fraction fitting all onsets within 10 ms.
- Voices: each chord goes to a free voice, the closest in pitch; overlaps are read as `_legato(20)`.
- Fields `{D, voice1, voice2...}` cut in bars of 2, 3, 4, 6, 8 or 12 beats, notes tied across bar lines (`C4&` ... `&C4`).
- Tempo changes: segments of fixed tempo, each starting exactly on its first onset.
- `_vel()`, `_legato()`, `_chan()` where they change; pedal and other switches (`_switchon(64,1)`) in a line of their own.
- Controllers (`controls.py`): `_pitchbend()`, `_press()`, `_mod()`, `_volume()`, `_pan()`; program changes `_script(MIDI program P)` (preceded by `_script(MIDI set basic channel to C)` and followed by `_script(MIDI set basic channel to 1)` for another channel, since the script ignores `_chan()`); other controllers `_script(MIDI controller #N = V channel C)`. The console attaches the five values to every note and sends those of its field when it starts; the values of a field also reach the fields written after it, whatever their channel. So every note gets the values of its channel at its start, all of them at the first note of each field. A rest sends only the values written right before it (since 2026-12-03), so rests get none; changes between onsets go to the line of the switches, before its rests (positions on the grid of the bar, divisions up to 1/32: finer ones made the dates of the notes drift); scripts and values the same on all channels and never changed are written once before the score. Polyphonic pressure isn't written (the console has no tool for it, except the script "MIDI decimal send", which the transcriber doesn't use): only counted in the report. Events after the last note (the fade-out of the console) and repeated values are ignored. The musical structures (`nested.py`, `phrases.py`, `speeds.py`) are tried only if nothing changes after the first note.

Results on the AI datasets of bolprocessor.org (3300 samples of 1 to 5 measures): 80 % with every note, onset, end and pedal change within 30 ms. Complete pieces (score → MIDI → new score → MIDI): Watch What Happens 96 % of onsets within 30 ms, Hungarian Rhapsody 90 %, La Campanella 69 %, Beethoven's fugue 35 % (see Limits).

## Nested structures (`nested.py`)

A single melodic line (one channel, onsets at least 30 ms apart, 3 to 200 notes) is also read as a nested structure such as Harm Visser's "Waves" (`-gr.Visser.Waves`): `{5, A B {3, A B {3, A B C D} C D} C D}`, each level playing its notes at a speed of its own. Runs of equal times between onsets give the speeds; a new speed opens an inner level, a speed of an open level closes the levels above it. Every inner level must last a whole number of units of its parent and have at least 2 notes of its own; `_legato()` is read from note ends. The result is played and compared like the others, and kept whenever it is as faithful as the best. On 493 examples of depth 1 to 3 with durations 2 to 5 (`ctests/-da.nestedPolymetry` has a selection), 476 structures were recovered (the outer duration may differ, compensated by the tempo: `_tempo(2) {5, ...}` = `_tempo(4/5) {2, ...}`); the others are lines in which two levels have the same speed, which can't be told apart. Polyphony (chords, several voices) is not read this way.

A whole piece of one channel without pedal (e.g. all of "Waves") is read by `phrases.py`: the grid on which phrases and rests start is the period whose multiples hold the most onsets beyond chance (as `calculatePeriod()` of `php/capture_analysis.php`; inner notes fall on fractions such as 5/7 of the beat, so they score on no grid); the notes are cut at onsets of that grid into phrases, each read as a nested structure (inner levels may follow each other), separated by rests; notes struck together are written `{A,B}`. Used only when at least 80 % of the notes are in phrases read this way and at most 10 % of the events are chords. "Waves" (365 notes): `_tempo(4/5)`, 18 phrases, 24 lines instead of 230, every onset within 30 ms.

A piece whose phrases change tempo inside (Harm Visser's "Shapes": `_tempo(7) C0 C2 C4 C6 _tempo(6) Bb4 G3 ...`) is read by `speeds.py`: each run of equal times between onsets is written `_tempo(r)` and its notes, r the number of notes per second; a longer time after the last note of a run is a rest; the articulation (`_staccato()` or `_legato()`) is the median of the note ends. Tempos are chosen together over the runs (beam search), simple and sharing their prime factors rather than closest to the onsets: the console places the notes of an item on a grid set by all its fractions, and fine ones (55/13, 47/16...) make its dates drift by 30 ms or more over a piece, whereas the tempos of the score reproduce the drift of the original. Where notes start while others sound, the voices are separated: arithmetic progressions of onsets, the longest first (a trill), notes left at their onsets being chords, chained into lines; they are written `{voice1, voice2, ...}`, each voice starting with a rest and ending with a simple rest so that all fields last the same (BP scales the fields to the first one). A chord joining notes of two voices with different velocities is written `{_vel(62) A#1, _vel(73) A#5}`. Not kept when fewer than 80 % of the note ends are within 30 ms (a performance, whose notes have various durations). "Shapes" (2086 notes, 205 s): 25 lines, 98.5 % of onsets and 94.4 % of note ends within 30 ms (performance method: 205 lines, 95.7 % and 85.1 %). Since 2026-12-30 keys 0 to 11 are written `C00` to `B00`, as the console reads them: written `C-1` to `B-1`, they were lost (3 notes of "Shapes", which then was no longer read as runs, since every note must be found). With the current console: 99.0 % of onsets.

## Performance method (`perf2bp.py`)

For human playing: the tempo changes all the time (rubato), chords are spread, notes are not on a grid.

- Beats: from the recording (librosa) for audio; from the onsets of the notes otherwise (autocorrelation, then dynamic programming). The result depends much on the exact beat period, so the script tries several periods and keeps the one whose replay is the most faithful.
- Segments of 2 beats, each `_tempo(bpm/60) {2, ...}`: the metronome value makes the console reach the next segment where the performer does, the error being carried over (no drift).
- Notes starting within 35 ms and ending within 80 ms make a chord, each note keeping its velocity: `{1/2,_vel(46) D4,D5}`.
- Onsets on fractions of the beat up to 1/12, never finer than 40 ms (finer durations made the console shift the following notes).

The best beats are then tried again **with more structure** (`free`, `regular`, `vtol` of `transcribe_performance()`), and this version is kept when it is as faithful (onsets within 1 %, sound ends within 2 %, no more notes unpaired); `--no-structure` skips it:

- **Pedal-free note ends** (`free_ends()`): a note released while the sustain pedal is held is not heard to end; it sounds until the pedal is released. Such a note is made to end at the next onset of its channel (or at the release of the pedal if no note starts before), provided the pedal is held from that date to its NoteOff: the sound is the same. Notes following each other then form lines and chords instead of notes padded with rests and tied across segments, and runs are written `{1, A B C D}`.
- **Regular divisions** (`regular_onsets()`): each beat gets one division (1, 2, 3, 4, 5, 6, 8 or 12; 5 since 2026-12-04, costing a little more than 4, as 3 and 6 do than 2 and 4) for all its onsets, the simplest whose points are the nearest, no onset moved by more than 45 ms; the writer then keeps the division on which an onset falls exactly (`EXACT_ONSETS`, `snap()` in `midi2bp.py`), since otherwise it took the first fraction within its tolerance, writing 2/5 of a beat as 5/12 (10 ms late at 618 ms, which lowered La Campanella from 96.6 to 94.9 % of onsets within 30 ms; with it, 96.5 %); before, each onset took the simplest fraction near it, so an even run came out as 1/4, 1/3, 1/6. A note moved earlier ends at the latest at the next onset of its key (otherwise the console missed ties).
- **Velocities by groups** (`smooth_velocities()`, `shared_velocity()` in `midi2bp.py`, option `--vel-tol N`, default 8 for audio, 0 for MIDI files): consecutive notes of a voice whose velocities lie within ±N of their mean get the mean; a chord whose own notes differ more keeps them (melody note louder than its accompaniment). The velocity that the first groups of most fields can take is written once before the expression (`_vel(71) {1, ...}`), which its fields and the following lines inherit; tied continuations get no `_vel()`. The velocities of a recording are estimates of the transcription model, so this removes noise rather than music. `_volume()` was not used: it is the volume of the channel (controller 7), which changes all notes sounding at that moment, including those held by the pedal, whereas a piano's velocity also sets its timbre.

The comparison gives the **ends of the sound**: the NoteOff of a note released under the sustain pedal is replaced by the release of the pedal, for the input and the replay. With pedal-free ends, the NoteOffs differ from the input (50 % within 30 ms) while the sound ends do not.

Result of 4 December 2026 for La Campanella played live (6 minutes, 5164 notes, 510 pedal changes; from the audio file in less than 5 minutes): beats of the recording, structured without regular divisions (with them, the console's dates drifted: 69.7 % of onsets), all notes, 96.3 % of onsets within 30 ms, 86.9 % of sound ends, 504 pedal changes of 510, mean velocity difference 2.7 (with ±8). Compared with the version of 30 November (same beats, no structure): 97 KB instead of 145, 2386 `_vel()` instead of 6545, 1746 ties instead of 3184, onsets 96.3 % instead of 95.5 % (2 notes unpaired before), sound ends 86.9 % instead of 88.8 %. With beats found from the onsets (618 ms) and regular divisions: 96.6 % of onsets, 85.4 % of sound ends, 2656 ties. The score has a tempo mark every two beats: it reproduces the performance, it is not an edited score. Fast passages (trills, chromatic runs) keep fine divisions. Beats of 930, 465 and 310 ms, tried because the piece is said to be in 6/8 (general knowledge, not measured), gave 78.5, 88.1 and 89.6 % of onsets: find the beats in the performance rather than impose a metre known from the score. These figures are those of the console of 4 December 2026. With the one of 30 December (dates calculated differently since 13 December), the same score has 85.6 % of onsets and 76.6 % of sound ends (slow drift, 20 ms on average); made again from the same notes (the present `ctests/-da.La_Campanella_Greiss`, followed by its minimised version): beats of 556 ms, 349 lines, 1602 ties, 93.1 % of onsets, 88.6 % of sound ends, 506 pedal changes. Beats of 620, 472 and 315 ms now give 90.8, 95.4 and 97.3 % of onsets, 465 and 310 ms 88.8 and 93.1 %: these percentages do not tell the metre.

## Reading the report

- **notes not paired**: notes of the input without a note of the same key within 100 ms in the replay (or the reverse). 0 is expected; a few come from very short repeated notes (trills, notes under 25 ms).
- **onsets within 30 ms**: the console quantizes dates to 10 ms, each side, so 30 ms is "the same performance". Above 95 %: excellent; 85 to 95 %: good, a few passages displaced; below 70 %: the method didn't suit the music (try the other one with `--exact` or `--performance`, or tell the user).
- **note ends**: less important than onsets; long differences come from notes cut by the next strike of the same key, or held by the pedal.
- **velocity**: should be 0 differences, except with velocities by groups (recordings), where the mean difference is given.
- **ends of the sound**: with the sustain pedal, compare these rather than the note ends.
- **pedal changes**: should be equal or nearly.
- **controller changes**: changes of the input found in the replay (same channel, kind and value) within 30 ms; changes closer than the grid of the bar are merged, keeping the last value.

## Limits

- Long pieces with many tempos (e.g. Beethoven's fugue, 18 minutes, exact method): the console's dates drift by up to about 0.1 s at tempo changes, because of its rounding of durations in heavily compressed items; the notes are all right.
- Recordings: the transcription model hears piano only; it may miss notes in fast or loud passages, add notes from resonance or noise, and its quality drops with reverberation, other instruments or voices. Its velocities and pedal are estimates.
- Multi-channel MIDI files are kept on their channels (`_chan()`). Polyphonic pressure is not transcribed.
- No measures, key or time signature are recovered from a performance; the bars of the exact method are chosen to cross as few notes as possible.
