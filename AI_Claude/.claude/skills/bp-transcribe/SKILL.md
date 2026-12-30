---
name: bp-transcribe
description: Transcribe a MIDI file, or an audio recording of solo piano, to a Bol Processor score (data project -da with its settings -se), and check that the console plays it back like the original. Use when the user wants to import, convert or transcribe a MIDI file or a recording into the Bol Processor.
---

# Transcribing MIDI files and recordings

The script `scripts/bptranscribe.py` turns a MIDI file, or a recording of solo piano, into a data project of the Bol Processor (`-da.NAME` and `-se.NAME` in `../ctests`). It plays the new score with the console and compares the result with the input, note by note. Details of the methods, the figures to expect and the limits: [reference/transcribe.md](reference/transcribe.md).

## Workflow

1. **Find the input file.** It must be inside the installation, usually in `../ctests`: you can't read the user's other folders (Downloads, Music...), and neither can the script. If the file is elsewhere, or not found, ask the user to copy it into the folder `ctests` of the Bol Processor, then go on; don't ask for permission to read another folder, and don't suggest `/add-dir`. Accepted: MIDI (`.mid`, `.midi`) and audio (`.wav`, `.mp3`, `.ogg`, `.flac`, `.m4a`, `.aiff`). Audio must be **solo piano**: the transcription model was trained on piano only.
2. **Choose the name** of the project, after the piece (e.g. `Campanella_Greiss`), and check with Glob that neither `../ctests/-da.NAME` nor `../ctests/-se.NAME` exists. The script refuses to overwrite a file anyway.
3. **For a recording, the first time only**: the audio tools must be installed (`--setup-audio`): about 1 GB downloaded (numpy, torch, librosa, the transcription model of 172 MB), a few minutes. **Ask the user before** running it. They go in `AI_Claude/.transcribe/`, which updates keep. The transcription of a recording then takes about half its duration (6 minutes of music: 3 minutes) plus the tests.
4. **Run**, from `AI_Claude`, one command (on Windows `python` or `py -3` instead of `python3`):

   ```
   python3 .claude/skills/bp-transcribe/scripts/bptranscribe.py INPUT --name NAME
   ```

   Options: `--performance` when the user says the MIDI file was played by a person (keyboard, recording), which saves the time of the exact method; `--exact` for a MIDI file made from a score; `--out DIR` to write elsewhere than `../ctests`; `--vel-tol N` to average velocities over groups within ±N (default 8 for recordings, 0 for MIDI files; 0 keeps every velocity); `--no-structure` to keep the performance version without pedal-free ends and regular divisions.
   Only Python 3 is needed; numpy, if installed, makes the search for tempos faster.
   The data page of the interface does the same with the button **Import MIDI or MusicXML file** (MIDI files only, not recordings): it adds the transcribed score on top of an existing data project. Mention it to users who prefer the interface.
5. **Read the report** of the script (see [reference/transcribe.md](reference/transcribe.md) for what the figures mean). The project is written even when the figures are poor: say so to the user.
6. **Report** to the user in musical terms, briefly:
   - the project created and how to listen: "open the project `-da.NAME` from the home page of the interface (folder ctests) and click PLAY";
   - how faithful the score is (e.g. "all 5164 notes, 97 % of them within 30 milliseconds of the recording, all pedal changes but 4");
   - what the score looks like: the tempo follows the performer (a tempo mark every two beats) or the piece has a few tempos and bars;
   - for a structured performance, what the line `Structure:` of the report says (whether onsets were put on regular divisions of the beat, whether velocities were averaged): don't describe it otherwise. The line `Written:` gives the number of `_vel()`, so there is no need to count them yourself;
   - for a recording: the notes are what the transcription model heard, which may miss or add notes on a noisy or reverberant recording; the user should listen and compare.

## Rules

- Never transcribe music the user isn't entitled to use: if they ask for a commercial recording found online, remind them of copyright and work only on files they provide.
- Don't change the files written by the script, except at the user's request (then follow the rules of the skill bp-compose: keep `NAME_bak`).
- One command at a time, from `AI_Claude`, with relative paths, as in the skill bp-compose.
