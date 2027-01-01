# Project files and their formats

BP identifies files by prefix: `-gr` grammar, `-da` data, `-se` settings, `-al` alphabet, `-so` sound-object prototypes, `-to` tonality (scales), `-cs` Csound instruments, `-sc` SuperCollider instruments, `-tb` time base, `-gl` glossary (grammars.md), `-in` interaction, `-wg` rule weights, `+sc` script. Older files may use suffixes instead (`NAME.bpgr`, `NAME.bpda`, `NAME.bpse`...).

## Header lines of a project

The first lines of a grammar or data project name the files it uses, one per line (after optional `//` comments):

```
// A short description of the piece
-se.MyPiece
-al.MyPiece
-so.MyPiece
-to.Vina
-cs.Vina
-tb.onebeat
-py.dancer
-li.stage
```

Where the interface finds them:

| Line | File looked for in |
|---|---|
| `-se.NAME`, `-al.NAME`, `-so.NAME`, `-gl.NAME`, `-in.NAME`, `-li.NAME` | the folder of the project |
| `-tb.NAME` | the top folder of the workspace (e.g. `ctests/`), even for a project in a subfolder |
| `-to.NAME` | `../tonality_resources_private/`, then `../tonality_resources/` |
| `-cs.NAME` | `../csound_resources_private/`, then `../csound_resources/` |
| `-sc.NAME` | `../supercollider_resources_private/`, then `../supercollider_resources/` |
| `-py.NAME` | program `NAME.py` of `../osc_resources_private/` or `../osc_resources/` (real-time OSC only, instruments.md) |

- An older form `-se.:NAME` names file `NAME` (no prefix).
- `-gr.NAME` in a data project names a grammar for analysis; `-da.NAME` in a grammar names data for analysis or learning weights.
- A project without `-se` gets default settings (60 beats per minute, English convention...). The interface then shows CHOOSE / CREATE buttons for settings: create a `-se` file for every new project, so that its tempo and note convention are explicit.
- Without `-cs` in Csound formats, the interface uses `-cs.0-default`; without `-sc` in SuperCollider, `-sc.0-default` (instruments.md).

## Settings (-se): JSON

Every field has the form `"Key": {"name": "...", "value": "...", "unit": "...", "boolean": "0|1"}`, values written as strings. The interface's settings page (`php/settings.php?file=...`) shows every field with its explanation.

**Create or change settings with the script `bpsettings.sh`**, run from `AI_Claude`. It writes a complete file, with its header naming it, and changes only the values given:

```sh
bash .claude/skills/bp-compose/scripts/bpsettings.sh ./-se.MyPiece --tempo 120
bash .claude/skills/bp-compose/scripts/bpsettings.sh ./-se.MyPiece --tempo 72.5 --convention french Seed=0
bash .claude/skills/bp-compose/scripts/bpsettings.sh ./-se.MyPiece --from ../ctests/-se.Mozart MaxItemsProduce=10
```

Without `--from`, an existing file is changed, and a new one is made from a complete model at 60 beats per minute, English note names, seed 1 and the pianoroll. `--tempo BPM` sets `Pclock`/`Qclock`; `--convention` is `english`, `french`, `indian` or `keys`; `KEY=VALUE` sets any field of the table below. Use `--from` to start from the settings of an example (e.g. its tonality options or MIDI values).

| Key | Meaning |
|---|---|
| `NoteConvention` | 0 English (`C4`), 1 Italian/French (`do3`), 2 Indian (`sa4`), 3 key numbers, 4 only names of tonal scales |
| `Pclock`, `Qclock` | metronome: **Pclock/Qclock is the period of a beat in seconds**. 60 beats/min: 1/1; 90: 2/3; 120: 1/2; 100: 3/5 |
| `Nature_of_time` | 1 striated (regular beats), 0 smooth |
| `Seed` | seed of the random generator (positive), 0 to shuffle at each run |
| `Improvize` | "Non-stop improvize": 1 to produce items again and again (grammars.md) |
| `MaxItemsProduce` | maximum number of items produced in a file (default 20) |
| `AllItems` | 1 to produce all items |
| `MaxConsoleTime` | time limit of computation, in seconds |
| `Quantization`, `Quantize` | dates rounded to this many ms (default 10), if `Quantize` is 1 |
| `DeftVelocity`, `DeftVolume`, `DeftPanoramic` | default MIDI values (1..127) |
| `DeftPitchbendRange` | default range of `_pitchbend()` in cents (0 = raw values 0..16383) |
| `C4key`, `A4freq` | key number of C4 (60) and diapason (440 Hz) |
| `DefaultBlockKey` | block key of scales (60) |
| `EndFadeOut` | seconds added at the end of MIDI files and Csound scores |
| `ShowGraphic`, `ShowPianoRoll`, `ShowObjectGraph` | graphics shown by the interface: pianoroll for notes, object graph for sound-objects |
| `ResetWeights`, `ResetFlags`, `ResetControllers` | reset rule weights, flags, MIDI controllers before each item |

`_mm()` in a grammar and the console options (`--seed`, `--english`...) take precedence over the settings.

## Alphabet (-al): text

```
// Bol Processor BP3
// Alphabet file saved as "-al.MyPiece". Date: ...

-so.MyPiece

// Comment
armsup armsdown clap wave
```

- The terminals, separated by spaces or newlines. A line `-so.NAME` names the prototype file of these terminals.
- Homomorphisms: a label line (e.g. `*`), followed by mappings `dha --> ta`, one per line; unmapped terminals are listed alone (`-al.dhadhatite`). The label is then used in grammars: `* (: A)` (grammars.md).
- Older alphabets have lines `-mi.NAME` or `-ho.NAME`: leave them.
- Terminals must not be notes of the current convention, nor start with an uppercase letter unless they are declared here (else they are variables). Single letters are fine (`a b c`, `A`…`Z` in `-al.robot_semaphore`).

## Sound-object prototypes (-so): JSON

A prototype gives a terminal of the alphabet a content (MIDI codes, a Csound score, or both) and timing properties. Without a prototype, a terminal is silent. Explanations: https://bolprocessor.org/sound-objects/, https://bolprocessor.org/time-setting-of-sound-objects/, https://bolprocessor.org/csound-objects/.

**To create prototypes, copy a complete prototype of an existing file and change it** (read the whole file first):
- Csound content only (time-objects moving a robot, notes of a Csound instrument): `../ctests/-so.robot_objects` (with `-al.robot_objects`), `../ctests/-so.robot_semaphore`.
- Spoken syllables (Csound score only, flag `Spoken`): `../ctests/-so.dhati` (with `-al.dhati`).
- MIDI codes: `../ctests/-so.abc1`, `../ctests/-so.tryObjects`, `../ctests/-so.EkDoTin`.

The file has a `header`, global keys (`Prototype tick key/channel/velocity`, `"Csound resource file"` naming the `-cs` file used by the Csound scores, e.g. `"csound_resources/-cs.Robot"`, `Comment on this file`) and `"Prototypes"`, a list with one object per terminal. Each field is `"Label": {"key": "Key", "value": ...}`. The important keys:

| Key | Meaning |
|---|---|
| `Name` | the terminal (must be in the alphabet) |
| `Type` | `MIDI_TYPE`, `CSOUND_TYPE`, `MIDI_CSOUND_TYPE` or `SILENT` |
| `Tref` | reference duration in ms: the duration of content that fills one beat. A terminal takes its place in the score like a note (one beat, more with `_`), and its content is scaled by (beats taken × period of the beat) / Tref, so with Tref equal to the duration of its content it fills its place exactly. Unless it is never rescaled (below) |
| `PivType`, `PivPos`, `PivMode` | pivot, the point of the object placed on its date: `PIVBEG` (beginning, default), `PIVEND`, `PIVMIDDLE`, `PIVBEGON`, `PIVENDOFF`, `PIVMIDDLEONOFF`, or `SETPIVOT` at `PivPos` ms (`FIXVALUE`) or percent (`PERCENT`) |
| `RescaleMode`, `FixScale`, `OkExpand`, `OkCompress`, `AlphaMin`, `AlphaMax` | `OK_RESCALE`: the object is stretched to the duration it gets, within `AlphaMin`…`AlphaMax` (0 = no limit); `NEVER_RESCALE` (with `FixScale` 1): it keeps its own duration (e.g. a clap at any tempo) |
| `CyclicMode`, `CyclicAfter`, `ForceIntegerCycles` | a cyclic object repeats its part after `CyclicAfter` (ms or percent) to fill a longer duration. **Repeated only if its rescale mode is not `OK_RESCALE`** (pitfalls.md) |
| `OkTransp`, `OkArticul`, `OkVolume`, `OkPan`, `OkMap`, `OkVelocity` | whether the object accepts transposition, articulation, volume, panoramic, key mapping, velocity changes (1/0) |
| `ContBeg`, `ContEnd`, `CoverBeg`, `CoverEnd`, `TruncBeg`, `TruncEnd`, `BreakTempo`, `DelayMode`, `ForwardMode` | time-setting constraints (continuity, covering by the next object, truncation, delay, break of tempo) |
| `Csound score` | a string `"<HTML>t 0 60<BR>i4 0.000 0.150 261.626 40 90 0 ; comment<BR>...</HTML>"`: score lines separated by `<BR>`, dates in beats of the `t` line, instruments and fields of the `-cs` file named on top |
| `MIDIcodesize`, `byte_1`, `time_1`, ... | MIDI content: the bytes in order, each with its date in ms (`144 60 72` = NoteOn key 60 velocity 72 on channel 1; NoteOff = NoteOn with velocity 0) |
| `Spoken` | 1: a spoken syllable, which gets accents and intonation from the `_tala()` of the item (scores.md). Written `"Spoken": {"key": "Spoken", "value": 1, "unit": "boolean"}`; copy a prototype of `../ctests/-so.dhati` |
| `Comment` | description of the object |

Fields left out take default values in the console, but keep them all: the interface's pages (`prototype.php`) expect them. After writing a `-so` file, check it with `python3 -m json.tool FILE > /dev/null` and test the project.

## Tonality (-to): JSON

Microtonal scales used by `_scale(name,blockkey)` (scores.md). **Prefer the scales of the fixed tonality files**, listed in instruments.md; the interface's tonality pages (`php/tonality.php`, `php/scale.php`) show them. Each scale has: `Name of this scale`, `Note names` (grades, last = octave), `Ratios as fractions` or `Ratios`, `Number of grades`, `Interval (ratio of the period)` (usually 2), `Base key`, `Base frequency`, `Comma`, and Csound table fields. To make a new scale, copy one from a fixed file into a new `-to` file in `../tonality_resources_private/` and change it, or ask the user to use the scale tools of the interface (import from SCALA files, temperaments). See https://bolprocessor.org/microtonality/.

## Time base (-tb): JSON

Ticks (e.g. a tala, a metronome click) superposed to each item in MIDI files and real-time MIDI. A metronome `Pclock` ticks in `Qclock` beats, and `Tracks`, each with `TickKey`, `TickChannel` (10 for General MIDI percussion: keys 76/77 wood blocks, 37 side stick), `TickVelocity`, `TickCycle` (beats per cycle), speed ratio `Ptick`/`Qtick`, `TickDuration` (ms) and `Ticks` (1 = tick, 0 = none, for the positions of the cycle). Copy one of `../ctests/-tb.*` (`-tb.onebeat`: one tick per beat; `-tb.tintal`, `-tb.rupak`... talas) into the top folder of the workspace, or let the user design it on the interface's time base page (`php/timebase.php`). Technical details: https://bolprocessor.org/tech-analysis-of-timebase/. Only the last `-tb` line of a project counts.

## Rule weights (-wg)

Created by the interface when learning weights from data. Not written by hand.

## Scripts (+sc, .bpsc): text

A script runs a series of instructions, one per line, from its page (`php/script.php`, RUN THIS SCRIPT); `//` starts a comment, and text after ` -- ` on a line is a remark. Example (`../ctests/+sc.tryMe`):

```
Note convention = English
Load settings -se.Visser2
Play - - {2,G4,E4,C4,- C5 - C5 {C5_-,A#4_ _}}
Run script +sc.trySubscript
```

`../php/script-instructions.txt` lists the instructions (columns separated by tabulations: name, status, argument); only those of status 1 work in BP3 (`Play «item»`, `Load grammar «filename»`, `Load settings «filename»`, `Produce items`, `Run script «filename»`, `Note convention English/French/Indian`, `Type «text»`, `MIDI file ON/OFF`, `Csound score ON/OFF`...). Files are named as on top of a project, in the folder of the script. The CHECK THIS SCRIPT button of its page marks each line ✓ (works), (no) or (soon); `bptest.sh` doesn't run scripts, so test the grammars and data they use instead. These are not the instructions of `_script()` in items, listed in `../php/console_strings.json`.

## Interaction (-in): text

A grammar or data with a line `-in.NAME` on top performs the tasks of that file when MIDI messages arrive on a MIDI input, in real time (real-time MIDI, and also real-time Csound, SuperCollider or OSC when MIDI ports are set). One instruction per line, `//` for comments; a line `Note convention = English` (or French, Indian) tells how to read its notes, without changing the project's. Example `../ctests/-in.koto3`, used by `-gr.koto3`; read `../ctests/-in.abc1` for the complete list. Main instructions (`note` is a key such as `C4`, `c` a MIDI channel):

- `IN Quit note channel c`, `IN Mute ON note channel c`, `IN Mute OFF ...`, `IN Play again item ...`, `IN Skip next item ...`
- `IN Start play note channel c` with `Synchronize start ON`, `IN Synchronize start ON-OFF note channel c`; `IN Synchro tag Wx = note channel c` (the performance waits at `<<Wx>>` until the key)
- `IN Param Kx = controller #y channel c` (or `Control parameter Kx = #y channel c`), `IN Parameter Kx = velocity note channel c` (or `Velocity parameter Kx = note channel c`): weights `<Kx>` of rules follow the controller or the velocity (grammars.md), from the next item derived
- `IN Set tempo controller #y channel c range r`, `IN Min p tick in q s note1 max p' tick in q' s note2 channel c`
- `IN On note channel c do INSTRUCTION` (a script instruction, e.g. `Beep`)
- `IN Volume instrument n = controller #y channel c`: in real-time Csound, SuperCollider and OSC only, the controller sets at once the volume of instrument `n` (the number of `_ins(n)` and of the `i` lines), also on the notes sounding, like a fader: 90 = unchanged, 127 = +12 dB, 64 ≈ −12 dB, 0 = silence; 90 until the controller moves. Instruments must apply it: those of `0-default.orc`, `Beethoven.orc`, `robot_horse.orc` (sounds of the joints of the robot horse, with "Sounds with real-time Csound" in real-time OSC) and the distributed SynthDefs do (opcode `bp_gain` reading channel `bp_gain_N`; SynthDef argument `gainbus`). Example: `-in.Beethoven-fugue-b-flat-major` in `Imported_MusicXML`
- `IN Pan instrument n = controller #y channel c`, `IN Reverb instrument n = controller #y channel c`: the same for the stereo position (64 = as in the score, 0 = fully left, 127 = fully right; channel `bp_pan_N`, opcodes `bp_live`/`bp_livepan`, SynthDef argument `panbus`) and the reverb send (64 = unchanged, 127 = 4 times more, 0 = dry; channel `bp_reverb_N`, SynthDef argument `revbus`)
- `Volume v1 = d1 dB, v2 = d2 dB controller #y channel c` (spaces ignored, optional `IN` on top, any word or none instead of `dB`): range of a volume controller, for every instrument following it; the level in dB is a straight line of log(value) through the two points (default `Volume 90 = 0 dB, 127 = 12 dB`), 0 is silence, unchanged until the controller moves. `Reverb ...` does the same for a reverb controller (default `Reverb 64 = 0 dB, 127 = 12 dB`)
- `IN Choose Kx1 Kx2 ... = pads k1 to k2 channel c colour v` (optional `IN`; pads may be listed: `pads 0 8 16`; `color` accepted; colour 0–127, default 21): a group of pads (keys given by their numbers) choosing one option: the pad pressed sets its parameter to 127 and the others of the group to 0. Write the rules with weights `<Kx1=127>`, `<Kx2>`...: the first parameter with a positive initial value is the choice at the start, and a weight of 0 is never chosen. Use "Non-stop improvize" with short items, since a choice is heard from the next item. If the controller is also a MIDI output of the same name (AKAI APC mini mk2: "Control" on MacOS), its pads are lit: option heard at 100 %, pad just pressed blinking until its option is heard, others at 25 %; the colour is the palette index of the APC mini mk2 (5 red, 9 orange, 13 yellow, 21 green, 45 blue, 53 magenta), or its name (`colour Green`) when the project names the glossary `-gl.AKAI_APCmini` on top: in an interaction file, every word that the project's glossary defines as a single number (`Green --> 21`, `Fader1 --> 48`, written `controller #Fader1`) is replaced by that number. Example: `-gr.robot_horse_pads` with `-in.robot_horse_pads` (pads 0–7 gait, 8–10 head, 16–17 tail)
- Faders read at the start: if the controller (an AKAI APC mini mk2) is declared as a MIDI output as well as an input, with the same name, the console asks it for the positions of its 9 faders (controllers #48 to #56 channel 1) when the performance starts, and they act as if they had just moved. Without an answer within 0.5 s, the window shows "Positions of the faders not received". Otherwise a controller assigned by the interaction file has no effect until it moves
- Which MIDI controllers: with any controller, faders and knobs (controller messages) set K values, the tempo and the volume, pan and reverb of instruments, and pads or keys (notes) choose options with `IN Choose`. To adapt a project such as `-gr.robot_horse_pads` to another controller, change the controller numbers, key numbers and channel of its `-in` file to those the device sends (ask the user for them, or for the device's documentation; don't guess them). With the AKAI APC mini mk2 only: reading the faders at the start (MIDI has no standard way to ask a controller where its faders are: other controllers ignore the request, the window shows "Positions of the faders not received", and each fader acts once it moves) and the lights of the pads (its palette). Other controllers' own ways of doing these are not supported.
- An output named like an input receives only the request and the lights if the `-in` file has groups of pads; otherwise it also receives the music, so a device used as input and output (e.g. a piano) plays as usual.
- If Ableton Live uses the same controller as a control surface, Live also reacts to its pads and faders and sends its own lights: tell the user to set its Control Surface to None in Live's MIDI settings, and Track and Remote to Off for its ports, while the Bol Processor uses it. Details: https://bolprocessor.org/interactions-in-midi-and-csound/#which-controllers and https://bolprocessor.org/ableton-live/#which-controllers
- Without a MIDI controller (OSC input): on the project page, the line "OSC input" (below the MIDI ports, real-time formats) turns on a UDP port (e.g. 7401) receiving `/bp/note key velocity [channel]`, `/bp/cc controller value [channel]`, `/bp/space`, `/bp/quit`... as if they came from a MIDI input, so the same `-in` file works. A project naming the glossary `-gl.AKAI_APCmini` and an `-in` file gets layouts made from that file, downloaded below that line: `NAME.tosc` for the app TouchOSC and `NAME_OpenStageControl.json` for the free program Open Stage Control (shown in a browser). Their pads are named after the comment of each `IN Choose` line (`// gait: stand, walk, trot`, one name per pad, separated by commas), their faders after the comments of the volume, pan and reverb lines, and the pads of groups are lit as on the APC mini mk2. So write such comments when you make an `-in` file. Details: https://bolprocessor.org/interactions-in-midi-and-csound/#osc-input

A key (note and channel) can be given to one task only. Details: https://bolprocessor.org/interactions-in-midi-and-csound/#interaction-files-in. `bptest.sh` passes the `-in` file of the project, and the console reports its incorrect lines and those with no effect in BP3 (`=> Interaction file: ...`); the interactions themselves can't be tested without a MIDI input: say so in your report.

## Synthesizer sound (-sy): text

A line `-sy.NAME` on top of a grammar or data names a setup of synthesizers, used in real-time MIDI only. It is a text file of `../synthub_resources_private/` giving an instrument to each part: lines `Part N = INSTRUMENT [channel C]` (N 1 to 30, channel 1 by default), e.g. `Part 2 = Flute_DX7`, played by the notes after `_part(2)`. INSTRUMENT is a file `INSTRUMENT.txt` of the same folder, downloaded by the user with the button "Sounds from SyntHub" of the project page.

- You may write or change a setup with the instruments found in this folder. Never write or change an instrument (system exclusive messages).
- Each part needs its own MIDI output, set by the user on the project page (GIVE EACH PART ITS OWN OUTPUT).
- Keep the `-sy` line when you change a project. Program changes are not sent to the output and channel of an instrument.

## Lights (-li): text

A grammar or data with a line `-li.NAME` on top controls stage lights (DMX512, sent by Art-Net or sACN) in real-time formats (real-time MIDI, Csound, SuperCollider, OSC). With a MIDI file, a Csound score or an event list, the console options `--cuesout FILE` (list of cues with dates) and `--dmxout FILE` (all levels, OLA show) write them to files; the interface does it by itself. The file describes the lamps and their cues. Example: `../ctests/-li.stage`, used by `-gr.lights` with `-al.stage`.

A cue is a time-object: put its name in the alphabet (no prototype needed) and write it in the score, in a field of its own, e.g. `{4, C4 E4 G4 E4, flash - flash -}`. Names are case-sensitive.

```
Fixture front = universe 0 channel 1: dimmer red green blue
Fixture back = universe 0 channel 5: red green blue
Group both = front back
Start front pan 50
Stop fade = 1 s
Cue sunrise
0% back red 0 blue 20, front dimmer 0
100% back red 100 green 60 blue 10
Cue flash
0 ms front dimmer 100 red 100 green 100 blue 100
250 ms front dimmer 0
Cue pulse repeat 500 ms
0% both red 100
100% both red 0
```

- Levels are 0 to 100 and change linearly between two lines. Dates are percentages of the duration of the object, or a time after its start (`ms`, `s`), in increasing order.
- `all` is the group of all fixtures; `-` stands for an unused channel. A channel keeps its last level after a cue, and follows the cue started last.
- Channels depend on the user's lamps: ask for them (or for the manual of the lamps), don't guess them. Without lamps, any channels will do: PRODUCE opens a window showing the lamps (simulated stage).
- Avoid fast flashes (more than 3 per second), which may cause seizures, and say so if the user asks for them. Never control anything dangerous by DMX.
- Messages for a lighting desk or a program having its own cues (example `../ctests/-li.desk`, used by `-gr.lights_desk` with `-al.desk`); a file may hold only messages, without fixtures:
  - In a cue, with a date: `0% osc /ADDRESS value...` (`5` integer, `0.5` float, `"text"`, `true`, `false`) or `0% msc go 12 list 1` (MIDI Show Control: `go`, `stop`, `resume`, `load`, `go off` with a cue number, `fire N`, `all off`, `restore`, `reset`). Not in a cue with `repeat`.
  - 0% and 100% act as a button pressed and released. `On start|pause|continue|end|panic osc ...` (or `msc ...`) for the transport; `MSC = device N` (default all).
  - Ask the user which desk it is and which messages it expects: don't guess them. The address of the desk is typed on the page of the project (line Lights, Settings); `msc` messages go to the MIDI outputs.
- Faders and pads: lines of the `-in` file of the project (example `../ctests/-in.lights_pads`, used by `-gr.lights_pads`):
  - `IN Light NAME = controller #y channel c`: level of a fixture, a group or `all` (127 = as in the cues, 0 = dark). Faders multiply each other.
  - `IN Blackout = pad k channel c colour v` (or `IN Blackout NAME = ...`): turns the lamps off, then on again.
  - `IN Cue NAME = pad k channel c colour v duration 250 ms`: plays the cue at once; 1 s without `duration`; `ms` or `s`, no percentage.
  - They need a `-li` file. The pad is a key number, given to one task only; a controller may also have other tasks.
- `bptest.sh` passes the `-li` file, and the console reports its incorrect lines (`=> Lights file, line N ignored: ...`).
