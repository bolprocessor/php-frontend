; String quartet orchestra for "-cs.Beethoven-fugue-b-flat-major"
; Bol Processor BP3, 2026-11-12
;
; Instruments:
;        1    violin    (part 1, first violin)
;        2    viola     (part 3)
;        3    cello     (part 4)
;        4    violin_2  (part 2, second violin: the violin recordings, its own stereo position)
; Effect:
;        Room      concert-hall reverb and peak limiter (outputs to file/speakers)
;
; The instruments play recordings of single notes from the University of Iowa
; Musical Instrument Samples (MIS), violin, viola and cello, arco, 2012 series.
; They are stored as FLAC files in "Iowa_strings/" next to this orchestra:
; every semitone of the range (violin G3-E7, viola C3-A6, cello C2-A5) at three
; dynamics (pp, mf, ff). See Iowa_strings/ReadMe.txt.
; The recordings have no vibrato: it is added by the instruments (see below).
; Each recording is tuned individually (they deviate from equal temperament by
; up to 50 cents), and looped with a crossfade when a note is longer than its sample.
; Beyond the range of its recordings, an instrument borrows those of its neighbour
; (e.g. cello notes above A5 use the viola's A string).
; Slow bow attacks in the recordings are shortened for short notes.
;
; Default instrument parameters used by BP3 (as in 0-default.orc):
;        p2    start time
;        p3    duration
;        p4    pitch in either octave point pitch-class or cps format
;
;    Volume (range 0-127) is supplied by performance control _volume() as
;        p5, p6    beginning & end volumes
;        p7        a table number containing the volume function (or 0)
;    When p7 is positive, the table is used instead of the beginning & end values
;
;    Pitchbend is supplied in cents as
;        p8,p9    beginning & end pitchbend values
;        p10        a table number containing the pitchbend function (or 0)
;    When p10 is positive, the table is used instead of the beginning & end values
;
; Optional parameters (used if the Csound resource file supplies them):
;        p11       attack velocity (_vel(), range 1-127)
;        p12, p13  beginning & end modulation (_mod(), range 0-16383)
;        p14       a table number containing the modulation function (or 0)
;        p15, p16  beginning & end panoramic (_pan(), range 0-127: 0 = left, 64 = centre, 127 = right)
;        p17       a table number containing the panoramic function (or 0)
;
; Stereo position:
;    It is set by the score with _pan(), and can change during a note (_pancont).
;    A _pan() value applies to the following notes of its part (or of its MIDI channel
;    if no part is specified), so "-da.Beethoven-fugue-b-flat-major" sets it only in
;    the first measure. Notes without any _pan() get 64 (centre).
;    Only when the score has no panoramic parameters (fewer than 17 parameters) is
;    the position taken from giPan below.
;
; Dynamics:
;    The velocity selects the recording (pp below 50, mf from 50 to 95, ff from 96)
;    and sets the level with the MIDI curve (velocity / 127)^2.
;    The volume is a further gain (volume / 90)^2, so the default volume 90 leaves
;    the level unchanged, and _volume() can make crescendos and diminuendos.
;    Without a velocity parameter, the beginning volume (p5) selects the recording
;    and the level is (volume / 127)^2.
;
; Vibrato:
;    Each note gets a natural vibrato: it starts after 60 ms and grows during 350 ms,
;    with a slightly irregular rate and depth. Short notes therefore have almost none.
;    Its depth is set by giVibDepth (in cents, + or -) and its rate by giVibRate (Hz) below.
;    Modulation (_mod) scales the depth: 8192 is the normal depth, 16383 twice
;    as deep, 1 no vibrato. Modulation 0, which BP3 sends when the score contains
;    no _mod(), also gives the normal depth.
;    Pressure is not used.

; This file looks best with a tab size = 4 spaces.

sr = 44100
ksmps = 16
nchnls = 2
0dbfs = 1.0

; Overall level of the notes (adjust if the output is too soft or the limiter works too hard)
giMaxNoteAmp = 0.7

; Settings of each instrument, index 1 to 4: violin, viola, cello, violin_2

; Recordings played by the instrument (1 = violin, 2 = viola, 3 = cello)
giRecordings[] fillarray 0, 1, 2, 3, 1

; Vibrato depth (cents) and rate (Hz)
giVibDepth[] fillarray 0, 16, 15, 13, 15
giVibRate[]  fillarray 0, 5.9, 5.6, 5.3, 5.7

; Stereo position (0 = left, 1 = right) used when the score has no panoramic parameters.
; As a quartet is seated from left to right: first violin, second violin, viola, cello.
; The values are those of _pan(23), _pan(76), _pan(102), _pan(48) in the score.
giPan[]      fillarray 0, 23/127, 76/127, 102/127, 48/127

; Release time (seconds) after the end of a note
giRelease[]  fillarray 0, 0.10, 0.12, 0.16, 0.10

; Lowest and highest MIDI keys of the recordings (index 1 to 3: violin, viola, cello)
giKeyLow[]   fillarray 0, 55, 48, 36
giKeyHigh[]  fillarray 0, 100, 93, 81

; -- WAVE TABLES --

; A fixed table number is required: "ftgen 0" would give number 101, which BP3 uses
; for the first table of its scores (101, 102, ...), so a score would replace the sine.
giSine    ftgen  99999, 0, 32769, 10, 1    ; sine wave
; Recordings are loaded when first played, as tables 20000 to 21151 (see StringNote).
; In real time, they are all loaded when the orchestra starts (see below).

; Sample map, filled at the end of this file
gSSmpFile[]       init 1152
giSmpPitch[]      init 1152
giSmpLoopStart[]  init 1152
giSmpLoopEnd[]    init 1152
giSmpXfade[]      init 1152
giSmpAttack[]     init 1152
giSmpGain[]       init 1152

; -- BUSES (global audio variables) --

gaDryL    init    0
gaDryR    init    0
gaRevIn   init    0
gaRevDryL init    0       ; reverb send of instruments controlled in real time (see STRING_INSTRUMENT)
gaRevDryR init    0

; -- CREATE EFFECT (held for the whole performance) --

;                     reverb feedback, cutoff, wet level, pre-delay (s)
schedule "Room", 0, -1, 0.82, 9000, 0.30, 0.025

; -- LOAD THE RECORDINGS IN REAL TIME --

; Loading a file when a note starts may interrupt the real-time output (clicks, distortion)
; when several notes need new files together. In real time (e.g. output to "dac"), all the
; recordings are loaded when the orchestra starts, before the Csound server accepts notes.
; This takes a second or two and about 360 MB of memory.
; This code runs after the sample map, which is filled at the end of this file.

; -- USER DEFINED OPCODES --

; An opcode to convert pitch parameters to cycles per second (cps).
; Parameters less than 15.0 are interpreted as octave.pitchclass format,
; otherwise they are assumed to be frequencies already in cps.
opcode bp_pitch, i, i
ipitchparm    xin

if (ipitchparm < 15.0) then
icps = cpspch(ipitchparm)
else
icps = ipitchparm
endif

xout    icps
endop

; This opcode takes the default BP parameters p3 thru p10 and
; returns two k-rate signals for the instrument's pitch and volume.
opcode bp_control, kk, iiiiiiii
idur, ip4, ip5, ip6, ip7, ip8, ip9, ip10  xin

ik1    = 1.0 / 127.0        ; scale Midi-range volumes (0-127)
ik2    = log(2.) / 1200.    ; constant to convert cents to frequency ratios
icps  bp_pitch  ip4
ifvol = ip7                ; volume table number
ifcents = ip10            ; pitchbend table number

kvol line ip5, idur, ip6
if (ifvol <= 0) goto volumelin
ilenvol = ftlen(ifvol)
kndxvol line 0, idur, ilenvol
kvol tablei kndxvol, ifvol

volumelin:
kcents line ip8, idur, ip9
if (ifcents <= 0) goto pitchbendlin
ilencents = ftlen(ifcents)
kndxcents line 0, idur, ilencents
kcents tablei kndxcents, ifcents

pitchbendlin:
kpitch = icps * exp(kcents * ik2)

xout    kpitch, kvol * ik1
endop

; A parameter given as beginning & end values, or as a table if its number is positive
opcode bp_param, k, iiii
idur, istart, iend, itable  xin
kval line istart, idur, iend
if (itable > 0) then
ilen = ftlen(itable)
kndx line 0, idur, ilen
kval tablei kndx, itable
endif
xout    kval
endop

; Gain of an instrument (p1) set in real time by BP3: when an interaction file ("-in") contains
; "IN Volume instrument N = controller #C channel M", BP3 sets the control channel "bp_gain_N"
; whenever the controller moves, so that it acts at once as a fader, also on the notes sounding
; (1 leaves the level unchanged). Before BP3 has set it, the channel does not exist and the gain is 1.
opcode bp_gain, k, i
iinstr  xin
Sname   sprintf  "bp_gain_%d", int(iinstr)
itype, imode, ictltype, idflt, imin, imax  chnparams  Sname
if itype == 0 then
kgain   = 1
else
igain   chnget   Sname       ; value when the note starts
ktarget chnget   Sname
kgain   init     igain
icoef   =        1 - exp(-log(2) * ksmps / (0.03 * sr))
kgain   =        kgain + (ktarget - kgain) * icoef   ; smoothed (half-time 30 ms) from the value at the start of the note
endif
xout    kgain
endop

; Pan and reverb send of an instrument (p1) set in real time by BP3: an interaction file ("-in") containing
; "IN Pan instrument N = controller #C channel M" or "IN Reverb instrument N = controller #C channel M" makes BP3
; set the control channel "bp_pan_N" (-1 to 1, 0 = unchanged) or "bp_reverb_N" (multiplier, 1 = unchanged)
; whenever the controller moves. A channel that BP3 has not set does not exist, and bp_live gives the default value.
opcode bp_live, k, Sii
Sparam, iinstr, idefault  xin
Sname   sprintf  "bp_%s_%d", Sparam, int(iinstr)
itype, imode, ictltype, idflt, imin, imax  chnparams  Sname
if itype == 0 then
kval    = idefault
else
ival    chnget   Sname       ; value when the note starts
ktarget chnget   Sname
kval    init     ival
icoef   =        1 - exp(-log(2) * ksmps / (0.03 * sr))
kval    =        kval + (ktarget - kval) * icoef   ; smoothed (half-time 30 ms) from the value at the start of the note
endif
xout    kval
endop

; Stereo position (0 = left, 1 = right) moved by "bp_pan_N" (c from -1 to 1):
; towards the left (p * (1 + c)) if c < 0, towards the right (p + (1 - p) * c) otherwise
opcode bp_livepan, k, ki
kpan, iinstr  xin
kc      bp_live  "pan", iinstr, 0
if kc < 0 then
kpan    = kpan * (1 + kc)
else
kpan    = kpan + (1 - kpan) * kc
endif
xout    kpan
endop

; One note of a bowed string instrument, played from the recordings
;    iinst: 1 = violin, 2 = viola, 3 = cello, 4 = violin_2
;    idur: duration of the note without its release
;    ivel: attack velocity (0 if not supplied)
;    imod1, imod2, imodtab: modulation (all 0 if not supplied)
opcode StringNote, a, iiiiiiiiiiiiii
iinst, idur, ip4, ip5, ip6, ip7, ip8, ip9, ip10, ivel, imod1, imod2, imodtab, irel  xin

ik2    = log(2.) / 1200.                            ; cents to frequency ratio
icps   bp_pitch  ip4
kpitch, kvol  bp_control  idur, ip4, ip5, ip6, ip7, ip8, ip9, ip10

; dynamics: choice of the recording and level
if (ivel > 0) then
idyn   = ivel
igain  = (ivel / 127) ^ 2
kvolgain = (kvol * 127 / 90) ^ 2
else
idyn   = ip5
igain  = 1
kvolgain = kvol ^ 2
endif
ilayer = (idyn < 50 ? 0 : (idyn < 96 ? 1 : 2))

; the recording nearest to the pitch. Beyond the range of its recordings, an instrument
; borrows those of its neighbour: e.g. cello notes above A5 use the viola's A string.
ikey   = round(69 + 12 * log(icps / 440) / log(2))
imap   = giRecordings[iinst]
while (ikey > giKeyHigh[imap] && imap > 1) do
imap   = imap - 1
od
while (ikey < giKeyLow[imap] && imap < 3) do
imap   = imap + 1
od
ikey   limit  ikey, giKeyLow[imap], giKeyHigh[imap]
idx    = (imap - 1) * 384 + ilayer * 128 + ikey
Sfile  = gSSmpFile[idx]
ifn    ftgenonce  20000 + idx, 0, 0, 1, Sfile, 0, 0, 1
irefcps = 440 * 2 ^ ((giSmpPitch[idx] - 69) / 12)    ; measured pitch of the recording
ils    = giSmpLoopStart[idx]
ile    = giSmpLoopEnd[idx]
ixf    = giSmpXfade[idx]

; Slow bow attacks of the recordings are shortened for short notes:
; the attack may last 70 ms for short notes, up to 310 ms for notes of 2 seconds or more.
iallow = 0.07 + 0.12 * (idur < 2 ? idur : 2)
istart = giSmpAttack[idx] - iallow
istart = (istart > 0 ? istart : 0)
ifadein = (istart > 0 ? 0.008 : 0.003)

; vibrato
imodon = (imod1 != 0 || imod2 != 0 || imodtab > 0 ? 1 : 0)
kmodf  = 1
if (imodon == 1) then
kmod   bp_param  idur, imod1, imod2, imodtab
kmodf  = kmod / 8192
endif
idepth = giVibDepth[iinst] * (0.85 + 0.3 * idyn / 127)  ; a little wider when louder
iphase random 0, 1                                      ; random values differ for each note,
iseed1 random 0, 1                                      ; but are the same each time the score is played
iseed2 random 0, 1
iseed3 random 0, 1
kvibenv linseg 0, 0.06, 0, 0.35, 1                      ; holds 1 after the rise
kvrate = giVibRate[iinst] + randi:k(0.35, 1.7, iseed1)
kvdep  = idepth * (1 + randi:k(0.2, 1.3, iseed2)) * kvibenv * kmodf
kvib   oscili  1, kvrate, giSine, iphase
kdrift randi   2, 0.7, iseed3                           ; slow intonation drift (cents)
kratio = kpitch * exp((kvib * kvdep + kdrift) * ik2) / irefcps
kam    = 1 + 0.004 * kvib * kvdep                       ; amplitude follows the vibrato

asig   flooper2  1, kratio, ils, ile, ixf, ifn, istart
asig   = asig * giSmpGain[idx]

; envelope: fade-in, sustain, release
isus   = idur - ifadein
isus   = (isus > 0.001 ? isus : 0.001)
kenv   transeg  0, ifadein, 0, 1, isus, 0, 1, irel, -3, 0

xout   asig * kenv * kam * igain * kvolgain * giMaxNoteAmp
endop

; -- INSTRUMENTS --

#define STRING_INSTRUMENT(INST) #
idur   = p3
if (idur < 0.01) then           ; BP3 may write notes of duration 0
turnoff
endif
irel   = giRelease[$INST]
p3     = idur + irel
ipc    = pcount()
ivel   = (ipc >= 11 ? p(11) : 0)
imod1  = (ipc >= 12 ? p(12) : 0)
imod2  = (ipc >= 13 ? p(13) : 0)
imodt  = (ipc >= 14 ? p(14) : 0)
asig   StringNote  $INST, idur, p4, p5, p6, p7, p8, p9, p10, ivel, imod1, imod2, imodt, irel
kmix   bp_gain  $INST                       ; volume controlled in real time (see bp_gain)
asig   = asig * kmix
if (ipc >= 17) then
kpan   bp_param  idur, p(15) / 127, p(16) / 127, p(17)
if (p(17) > 0) then
kpan   = kpan / 127
endif
kpan   limit  kpan, 0, 1
else
kpan   = giPan[$INST]
endif
kpan   bp_livepan  kpan, $INST               ; pan controlled in real time (see bp_livepan)
kverb  bp_live  "reverb", $INST, 1           ; reverb send controlled in real time (multiplier, see bp_live)
kpan   = kpan * $M_PI_2
gaDryL = gaDryL + asig * cos(kpan)
gaDryR = gaDryR + asig * sin(kpan)
gaRevIn = gaRevIn + asig * kverb
gaRevDryL = gaRevDryL + asig * cos(kpan) * (kverb - 1)   ; the part of the dry sound that Room sends to its reverb
gaRevDryR = gaRevDryR + asig * sin(kpan) * (kverb - 1)
#

; Violin (first violin)
instr 1
$STRING_INSTRUMENT(1)
endin

; Viola
instr 2
$STRING_INSTRUMENT(2)
endin

; Cello
instr 3
$STRING_INSTRUMENT(3)
endin

; Violin_2 (second violin)
instr 4
$STRING_INSTRUMENT(4)
endin

; -- EFFECT INSTRUMENT --

; Concert-hall reverb and peak limiter
;    p4    feedback level (range 0-1), sets the length of the reverb
;    p5    filter cutoff frequency of the reverb
;    p6    wet level (range 0-1)
;    p7    pre-delay (seconds)
instr Room
ifeedbk = p4
icutoff = p5
iwet   = p6
ipredel = p7

adryl  = gaDryL
adryr  = gaDryR
ain    = gaRevIn
arevdryl = gaRevDryL
arevdryr = gaRevDryR
gaDryL = 0
gaDryR = 0
gaRevIn = 0
gaRevDryL = 0
gaRevDryR = 0

; the reverb input keeps the stereo position of each instrument only partly,
; and its low end is reduced so that the cello does not sound muddy
ain    butterhp  ain, 120
ain    delay     ain, ipredel
arevl, arevr  reverbsc  ain + 0.5 * (adryl + arevdryl), ain + 0.5 * (adryr + arevdryr), ifeedbk, icutoff

aoutl  dcblock2  adryl + iwet * arevl
aoutr  dcblock2  adryr + iwet * arevr

; Peak limiter: signals below -6 dBFS (amplitude 0.5) pass unchanged, louder
; peaks are squeezed under 0 dBFS instead of clipping. Both channels share one
; detector so the stereo image does not move during peaks.
; The 50 ms look-ahead delays the whole output by 50 ms.
adetect  max        abs(aoutl), abs(aoutr)
aoutl    compress2  aoutl, adetect, -90, -6, -3, 1000, 0.0002, 0.2, 0.05
aoutr    compress2  aoutr, adetect, -90, -6, -3, 1000, 0.0002, 0.2, 0.05
aoutl    limit      aoutl, -0.99, 0.99    ; safety net for any residual overshoot
aoutr    limit      aoutr, -0.99, 0.99

outs     aoutl, aoutr
endin

; -- SAMPLE MAP --

; Generated from the University of Iowa MIS recordings (see Iowa_strings/ReadMe.txt)
; index = (instrument - 1) * 384 + layer * 128 + MIDI key   (layer 0 = pp, 1 = mf, 2 = ff)
; giSmpPitch = measured pitch of the recording (MIDI key, fractional), giSmpLoopStart/End/Xfade (seconds),
; giSmpAttack = time (s) to reach the steady level, giSmpGain = level correction
gSSmpFile[55] = "Iowa_strings/violin/violin_pp_055_G.flac"
giSmpPitch[55] = 55.020
giSmpLoopStart[55] = 1.27959
giSmpLoopEnd[55] = 2.18000
giSmpXfade[55] = 0.350
giSmpAttack[55] = 0.208
giSmpGain[55] = 1.000
gSSmpFile[56] = "Iowa_strings/violin/violin_pp_056_G.flac"
giSmpPitch[56] = 55.823
giSmpLoopStart[56] = 1.45358
giSmpLoopEnd[56] = 2.64000
giSmpXfade[56] = 0.350
giSmpAttack[56] = 0.501
giSmpGain[56] = 1.000
gSSmpFile[57] = "Iowa_strings/violin/violin_pp_057_G.flac"
giSmpPitch[57] = 57.080
giSmpLoopStart[57] = 1.88179
giSmpLoopEnd[57] = 2.58000
giSmpXfade[57] = 0.250
giSmpAttack[57] = 0.166
giSmpGain[57] = 1.000
gSSmpFile[58] = "Iowa_strings/violin/violin_pp_058_G.flac"
giSmpPitch[58] = 57.936
giSmpLoopStart[58] = 0.93830
giSmpLoopEnd[58] = 2.20000
giSmpXfade[58] = 0.150
giSmpAttack[58] = 0.287
giSmpGain[58] = 1.000
gSSmpFile[59] = "Iowa_strings/violin/violin_pp_059_G.flac"
giSmpPitch[59] = 59.064
giSmpLoopStart[59] = 1.87764
giSmpLoopEnd[59] = 2.62000
giSmpXfade[59] = 0.250
giSmpAttack[59] = 0.154
giSmpGain[59] = 1.000
gSSmpFile[60] = "Iowa_strings/violin/violin_pp_060_G.flac"
giSmpPitch[60] = 59.900
giSmpLoopStart[60] = 2.44392
giSmpLoopEnd[60] = 2.92000
giSmpXfade[60] = 0.150
giSmpAttack[60] = 0.114
giSmpGain[60] = 1.000
gSSmpFile[61] = "Iowa_strings/violin/violin_pp_061_G.flac"
giSmpPitch[61] = 60.773
giSmpLoopStart[61] = 2.46295
giSmpLoopEnd[61] = 2.92000
giSmpXfade[61] = 0.150
giSmpAttack[61] = 0.760
giSmpGain[61] = 1.000
gSSmpFile[62] = "Iowa_strings/violin/violin_pp_062_D.flac"
giSmpPitch[62] = 62.060
giSmpLoopStart[62] = 1.37714
giSmpLoopEnd[62] = 2.64000
giSmpXfade[62] = 0.350
giSmpAttack[62] = 0.166
giSmpGain[62] = 1.000
gSSmpFile[63] = "Iowa_strings/violin/violin_pp_063_D.flac"
giSmpPitch[63] = 62.753
giSmpLoopStart[63] = 1.65692
giSmpLoopEnd[63] = 2.26000
giSmpXfade[63] = 0.150
giSmpAttack[63] = 0.225
giSmpGain[63] = 1.000
gSSmpFile[64] = "Iowa_strings/violin/violin_pp_064_D.flac"
giSmpPitch[64] = 64.010
giSmpLoopStart[64] = 1.59723
giSmpLoopEnd[64] = 2.72000
giSmpXfade[64] = 0.350
giSmpAttack[64] = 0.449
giSmpGain[64] = 1.000
gSSmpFile[65] = "Iowa_strings/violin/violin_pp_065_D.flac"
giSmpPitch[65] = 65.007
giSmpLoopStart[65] = 0.82399
giSmpLoopEnd[65] = 2.78000
giSmpXfade[65] = 0.150
giSmpAttack[65] = 0.363
giSmpGain[65] = 1.000
gSSmpFile[66] = "Iowa_strings/violin/violin_pp_066_D.flac"
giSmpPitch[66] = 66.020
giSmpLoopStart[66] = 1.44229
giSmpLoopEnd[66] = 2.80000
giSmpXfade[66] = 0.150
giSmpAttack[66] = 0.202
giSmpGain[66] = 1.000
gSSmpFile[67] = "Iowa_strings/violin/violin_pp_067_G.flac"
giSmpPitch[67] = 66.985
giSmpLoopStart[67] = 1.00381
giSmpLoopEnd[67] = 1.56000
giSmpXfade[67] = 0.100
giSmpAttack[67] = 0.120
giSmpGain[67] = 1.000
gSSmpFile[68] = "Iowa_strings/violin/violin_pp_068_D.flac"
giSmpPitch[68] = 68.304
giSmpLoopStart[68] = 2.02249
giSmpLoopEnd[68] = 2.92000
giSmpXfade[68] = 0.350
giSmpAttack[68] = 0.070
giSmpGain[68] = 1.000
gSSmpFile[69] = "Iowa_strings/violin/violin_pp_069_A.flac"
giSmpPitch[69] = 69.067
giSmpLoopStart[69] = 0.40104
giSmpLoopEnd[69] = 2.42000
giSmpXfade[69] = 0.350
giSmpAttack[69] = 0.303
giSmpGain[69] = 1.000
gSSmpFile[70] = "Iowa_strings/violin/violin_pp_070_A.flac"
giSmpPitch[70] = 69.788
giSmpLoopStart[70] = 1.01780
giSmpLoopEnd[70] = 1.78000
giSmpXfade[70] = 0.100
giSmpAttack[70] = 0.323
giSmpGain[70] = 1.000
gSSmpFile[71] = "Iowa_strings/violin/violin_pp_071_A.flac"
giSmpPitch[71] = 71.104
giSmpLoopStart[71] = 1.20052
giSmpLoopEnd[71] = 2.52000
giSmpXfade[71] = 0.040
giSmpAttack[71] = 0.692
giSmpGain[71] = 1.000
gSSmpFile[72] = "Iowa_strings/violin/violin_pp_072_D.flac"
giSmpPitch[72] = 72.111
giSmpLoopStart[72] = 1.06197
giSmpLoopEnd[72] = 2.32000
giSmpXfade[72] = 0.350
giSmpAttack[72] = 0.110
giSmpGain[72] = 1.000
gSSmpFile[73] = "Iowa_strings/violin/violin_pp_073_G.flac"
giSmpPitch[73] = 72.990
giSmpLoopStart[73] = 1.93778
giSmpLoopEnd[73] = 2.92000
giSmpXfade[73] = 0.150
giSmpAttack[73] = 0.429
giSmpGain[73] = 1.000
gSSmpFile[74] = "Iowa_strings/violin/violin_pp_074_A.flac"
giSmpPitch[74] = 74.100
giSmpLoopStart[74] = 1.28000
giSmpLoopEnd[74] = 1.86000
giSmpXfade[74] = 0.250
giSmpAttack[74] = 1.056
giSmpGain[74] = 1.000
gSSmpFile[75] = "Iowa_strings/violin/violin_pp_075_A.flac"
giSmpPitch[75] = 75.000
giSmpLoopStart[75] = 1.76166
giSmpLoopEnd[75] = 2.70000
giSmpXfade[75] = 0.040
giSmpAttack[75] = 0.617
giSmpGain[75] = 1.000
gSSmpFile[76] = "Iowa_strings/violin/violin_pp_076_E.flac"
giSmpPitch[76] = 76.052
giSmpLoopStart[76] = 0.97941
giSmpLoopEnd[76] = 2.04000
giSmpXfade[76] = 0.350
giSmpAttack[76] = 0.000
giSmpGain[76] = 1.000
gSSmpFile[77] = "Iowa_strings/violin/violin_pp_077_E.flac"
giSmpPitch[77] = 76.859
giSmpLoopStart[77] = 1.05891
giSmpLoopEnd[77] = 2.06000
giSmpXfade[77] = 0.350
giSmpAttack[77] = 0.421
giSmpGain[77] = 1.000
gSSmpFile[78] = "Iowa_strings/violin/violin_pp_078_E.flac"
giSmpPitch[78] = 78.151
giSmpLoopStart[78] = 1.75814
giSmpLoopEnd[78] = 2.48000
giSmpXfade[78] = 0.150
giSmpAttack[78] = 0.621
giSmpGain[78] = 1.000
gSSmpFile[79] = "Iowa_strings/violin/violin_pp_079_E.flac"
giSmpPitch[79] = 79.086
giSmpLoopStart[79] = 1.89891
giSmpLoopEnd[79] = 2.76000
giSmpXfade[79] = 0.350
giSmpAttack[79] = 0.441
giSmpGain[79] = 1.000
gSSmpFile[80] = "Iowa_strings/violin/violin_pp_080_E.flac"
giSmpPitch[80] = 80.083
giSmpLoopStart[80] = 0.95880
giSmpLoopEnd[80] = 2.16000
giSmpXfade[80] = 0.150
giSmpAttack[80] = 0.575
giSmpGain[80] = 1.000
gSSmpFile[81] = "Iowa_strings/violin/violin_pp_081_E.flac"
giSmpPitch[81] = 81.081
giSmpLoopStart[81] = 0.69853
giSmpLoopEnd[81] = 1.18000
giSmpXfade[81] = 0.150
giSmpAttack[81] = 0.477
giSmpGain[81] = 1.000
gSSmpFile[82] = "Iowa_strings/violin/violin_pp_082_E.flac"
giSmpPitch[82] = 81.993
giSmpLoopStart[82] = 0.59422
giSmpLoopEnd[82] = 1.13424
giSmpXfade[82] = 0.100
giSmpAttack[82] = 0.052
giSmpGain[82] = 1.000
gSSmpFile[83] = "Iowa_strings/violin/violin_pp_083_E.flac"
giSmpPitch[83] = 83.036
giSmpLoopStart[83] = 0.78036
giSmpLoopEnd[83] = 1.60000
giSmpXfade[83] = 0.100
giSmpAttack[83] = 0.257
giSmpGain[83] = 1.000
gSSmpFile[84] = "Iowa_strings/violin/violin_pp_084_E.flac"
giSmpPitch[84] = 84.049
giSmpLoopStart[84] = 1.31943
giSmpLoopEnd[84] = 2.06000
giSmpXfade[84] = 0.040
giSmpAttack[84] = 0.231
giSmpGain[84] = 1.000
gSSmpFile[85] = "Iowa_strings/violin/violin_pp_085_E.flac"
giSmpPitch[85] = 85.178
giSmpLoopStart[85] = 1.15887
giSmpLoopEnd[85] = 2.00000
giSmpXfade[85] = 0.250
giSmpAttack[85] = 0.291
giSmpGain[85] = 1.000
gSSmpFile[86] = "Iowa_strings/violin/violin_pp_086_E.flac"
giSmpPitch[86] = 86.050
giSmpLoopStart[86] = 1.04091
giSmpLoopEnd[86] = 1.50000
giSmpXfade[86] = 0.040
giSmpAttack[86] = 0.401
giSmpGain[86] = 1.000
gSSmpFile[87] = "Iowa_strings/violin/violin_pp_087_E.flac"
giSmpPitch[87] = 86.955
giSmpLoopStart[87] = 1.07927
giSmpLoopEnd[87] = 1.68000
giSmpXfade[87] = 0.040
giSmpAttack[87] = 0.798
giSmpGain[87] = 1.000
gSSmpFile[88] = "Iowa_strings/violin/violin_pp_088_E.flac"
giSmpPitch[88] = 88.174
giSmpLoopStart[88] = 2.13923
giSmpLoopEnd[88] = 2.66000
giSmpXfade[88] = 0.100
giSmpAttack[88] = 0.918
giSmpGain[88] = 1.000
gSSmpFile[89] = "Iowa_strings/violin/violin_pp_089_E.flac"
giSmpPitch[89] = 88.836
giSmpLoopStart[89] = 1.53964
giSmpLoopEnd[89] = 2.04000
giSmpXfade[89] = 0.100
giSmpAttack[89] = 0.403
giSmpGain[89] = 1.000
gSSmpFile[90] = "Iowa_strings/violin/violin_pp_090_E.flac"
giSmpPitch[90] = 90.208
giSmpLoopStart[90] = 1.10020
giSmpLoopEnd[90] = 1.74000
giSmpXfade[90] = 0.040
giSmpAttack[90] = 0.561
giSmpGain[90] = 1.000
gSSmpFile[91] = "Iowa_strings/violin/violin_pp_091_E.flac"
giSmpPitch[91] = 91.163
giSmpLoopStart[91] = 1.77939
giSmpLoopEnd[91] = 2.26000
giSmpXfade[91] = 0.040
giSmpAttack[91] = 1.111
giSmpGain[91] = 1.000
gSSmpFile[92] = "Iowa_strings/violin/violin_pp_092_E.flac"
giSmpPitch[92] = 91.897
giSmpLoopStart[92] = 1.04048
giSmpLoopEnd[92] = 1.86000
giSmpXfade[92] = 0.040
giSmpAttack[92] = 0.545
giSmpGain[92] = 1.000
gSSmpFile[93] = "Iowa_strings/violin/violin_pp_093_E.flac"
giSmpPitch[93] = 93.016
giSmpLoopStart[93] = 0.65934
giSmpLoopEnd[93] = 1.42000
giSmpXfade[93] = 0.040
giSmpAttack[93] = 0.563
giSmpGain[93] = 1.000
gSSmpFile[94] = "Iowa_strings/violin/violin_pp_094_E.flac"
giSmpPitch[94] = 94.004
giSmpLoopStart[94] = 0.78299
giSmpLoopEnd[94] = 1.29789
giSmpXfade[94] = 0.100
giSmpAttack[94] = 0.363
giSmpGain[94] = 1.000
gSSmpFile[95] = "Iowa_strings/violin/violin_pp_095_E.flac"
giSmpPitch[95] = 95.108
giSmpLoopStart[95] = 1.54045
giSmpLoopEnd[95] = 2.28000
giSmpXfade[95] = 0.040
giSmpAttack[95] = 0.154
giSmpGain[95] = 1.000
gSSmpFile[96] = "Iowa_strings/violin/violin_pp_096_E.flac"
giSmpPitch[96] = 95.862
giSmpLoopStart[96] = 0.98050
giSmpLoopEnd[96] = 1.50000
giSmpXfade[96] = 0.150
giSmpAttack[96] = 0.148
giSmpGain[96] = 1.000
gSSmpFile[97] = "Iowa_strings/violin/violin_pp_097_E.flac"
giSmpPitch[97] = 96.879
giSmpLoopStart[97] = 0.54052
giSmpLoopEnd[97] = 0.96000
giSmpXfade[97] = 0.060
giSmpAttack[97] = 0.307
giSmpGain[97] = 1.000
gSSmpFile[98] = "Iowa_strings/violin/violin_pp_098_E.flac"
giSmpPitch[98] = 98.166
giSmpLoopStart[98] = 0.70005
giSmpLoopEnd[98] = 1.14000
giSmpXfade[98] = 0.040
giSmpAttack[98] = 0.156
giSmpGain[98] = 1.000
gSSmpFile[99] = "Iowa_strings/violin/violin_pp_098_E.flac"
giSmpPitch[99] = 98.166
giSmpLoopStart[99] = 0.70005
giSmpLoopEnd[99] = 1.14000
giSmpXfade[99] = 0.040
giSmpAttack[99] = 0.156
giSmpGain[99] = 1.000
gSSmpFile[100] = "Iowa_strings/violin/violin_pp_100_E.flac"
giSmpPitch[100] = 100.141
giSmpLoopStart[100] = 1.47812
giSmpLoopEnd[100] = 1.94671
giSmpXfade[100] = 0.060
giSmpAttack[100] = 0.166
giSmpGain[100] = 1.000
gSSmpFile[183] = "Iowa_strings/violin/violin_mf_055_G.flac"
giSmpPitch[183] = 54.992
giSmpLoopStart[183] = 0.52286
giSmpLoopEnd[183] = 1.92000
giSmpXfade[183] = 0.350
giSmpAttack[183] = 0.289
giSmpGain[183] = 1.000
gSSmpFile[184] = "Iowa_strings/violin/violin_mf_056_G.flac"
giSmpPitch[184] = 55.833
giSmpLoopStart[184] = 0.36580
giSmpLoopEnd[184] = 2.06000
giSmpXfade[184] = 0.250
giSmpAttack[184] = 0.100
giSmpGain[184] = 1.000
gSSmpFile[185] = "Iowa_strings/violin/violin_mf_057_G.flac"
giSmpPitch[185] = 57.080
giSmpLoopStart[185] = 0.54612
giSmpLoopEnd[185] = 2.22000
giSmpXfade[185] = 0.040
giSmpAttack[185] = 0.311
giSmpGain[185] = 1.000
gSSmpFile[186] = "Iowa_strings/violin/violin_mf_058_G.flac"
giSmpPitch[186] = 57.803
giSmpLoopStart[186] = 0.39900
giSmpLoopEnd[186] = 2.18000
giSmpXfade[186] = 0.040
giSmpAttack[186] = 0.116
giSmpGain[186] = 1.000
gSSmpFile[187] = "Iowa_strings/violin/violin_mf_059_G.flac"
giSmpPitch[187] = 59.140
giSmpLoopStart[187] = 0.88560
giSmpLoopEnd[187] = 2.22000
giSmpXfade[187] = 0.250
giSmpAttack[187] = 0.122
giSmpGain[187] = 1.000
gSSmpFile[188] = "Iowa_strings/violin/violin_mf_060_G.flac"
giSmpPitch[188] = 60.048
giSmpLoopStart[188] = 0.33639
giSmpLoopEnd[188] = 1.18000
giSmpXfade[188] = 0.060
giSmpAttack[188] = 0.094
giSmpGain[188] = 1.000
gSSmpFile[189] = "Iowa_strings/violin/violin_mf_061_G.flac"
giSmpPitch[189] = 61.239
giSmpLoopStart[189] = 0.93596
giSmpLoopEnd[189] = 2.40000
giSmpXfade[189] = 0.150
giSmpAttack[189] = 0.098
giSmpGain[189] = 1.000
gSSmpFile[190] = "Iowa_strings/violin/violin_mf_062_D.flac"
giSmpPitch[190] = 62.049
giSmpLoopStart[190] = 1.05950
giSmpLoopEnd[190] = 2.16000
giSmpXfade[190] = 0.350
giSmpAttack[190] = 0.100
giSmpGain[190] = 1.000
gSSmpFile[191] = "Iowa_strings/violin/violin_mf_063_D.flac"
giSmpPitch[191] = 62.840
giSmpLoopStart[191] = 0.85823
giSmpLoopEnd[191] = 2.90000
giSmpXfade[191] = 0.040
giSmpAttack[191] = 0.118
giSmpGain[191] = 1.000
gSSmpFile[192] = "Iowa_strings/violin/violin_mf_064_D.flac"
giSmpPitch[192] = 64.216
giSmpLoopStart[192] = 0.39639
giSmpLoopEnd[192] = 1.88000
giSmpXfade[192] = 0.040
giSmpAttack[192] = 0.233
giSmpGain[192] = 1.000
gSSmpFile[193] = "Iowa_strings/violin/violin_mf_065_D.flac"
giSmpPitch[193] = 65.128
giSmpLoopStart[193] = 0.71639
giSmpLoopEnd[193] = 2.38000
giSmpXfade[193] = 0.100
giSmpAttack[193] = 0.303
giSmpGain[193] = 1.000
gSSmpFile[194] = "Iowa_strings/violin/violin_mf_066_D.flac"
giSmpPitch[194] = 66.319
giSmpLoopStart[194] = 1.16288
giSmpLoopEnd[194] = 2.60000
giSmpXfade[194] = 0.150
giSmpAttack[194] = 0.152
giSmpGain[194] = 1.000
gSSmpFile[195] = "Iowa_strings/violin/violin_mf_067_D.flac"
giSmpPitch[195] = 67.074
giSmpLoopStart[195] = 0.49639
giSmpLoopEnd[195] = 2.16000
giSmpXfade[195] = 0.350
giSmpAttack[195] = 0.078
giSmpGain[195] = 1.000
gSSmpFile[196] = "Iowa_strings/violin/violin_mf_069_D.flac"
giSmpPitch[196] = 68.514
giSmpLoopStart[196] = 0.26345
giSmpLoopEnd[196] = 1.96000
giSmpXfade[196] = 0.350
giSmpAttack[196] = 0.136
giSmpGain[196] = 1.000
gSSmpFile[197] = "Iowa_strings/violin/violin_mf_069_A.flac"
giSmpPitch[197] = 69.041
giSmpLoopStart[197] = 1.61764
giSmpLoopEnd[197] = 2.48000
giSmpXfade[197] = 0.150
giSmpAttack[197] = 0.034
giSmpGain[197] = 1.000
gSSmpFile[198] = "Iowa_strings/violin/violin_mf_070_A.flac"
giSmpPitch[198] = 69.813
giSmpLoopStart[198] = 0.95998
giSmpLoopEnd[198] = 2.54000
giSmpXfade[198] = 0.060
giSmpAttack[198] = 0.088
giSmpGain[198] = 1.000
gSSmpFile[199] = "Iowa_strings/violin/violin_mf_071_A.flac"
giSmpPitch[199] = 71.093
giSmpLoopStart[199] = 1.03757
giSmpLoopEnd[199] = 2.50000
giSmpXfade[199] = 0.150
giSmpAttack[199] = 0.106
giSmpGain[199] = 1.000
gSSmpFile[200] = "Iowa_strings/violin/violin_mf_072_A.flac"
giSmpPitch[200] = 72.139
giSmpLoopStart[200] = 1.17898
giSmpLoopEnd[200] = 2.78000
giSmpXfade[200] = 0.040
giSmpAttack[200] = 0.311
giSmpGain[200] = 1.000
gSSmpFile[201] = "Iowa_strings/violin/violin_mf_073_A.flac"
giSmpPitch[201] = 73.167
giSmpLoopStart[201] = 1.03828
giSmpLoopEnd[201] = 2.54000
giSmpXfade[201] = 0.040
giSmpAttack[201] = 0.048
giSmpGain[201] = 1.000
gSSmpFile[202] = "Iowa_strings/violin/violin_mf_074_A.flac"
giSmpPitch[202] = 74.061
giSmpLoopStart[202] = 1.04234
giSmpLoopEnd[202] = 2.02000
giSmpXfade[202] = 0.040
giSmpAttack[202] = 0.102
giSmpGain[202] = 1.000
gSSmpFile[203] = "Iowa_strings/violin/violin_mf_075_A.flac"
giSmpPitch[203] = 75.134
giSmpLoopStart[203] = 0.99823
giSmpLoopEnd[203] = 2.12000
giSmpXfade[203] = 0.040
giSmpAttack[203] = 0.106
giSmpGain[203] = 1.000
gSSmpFile[204] = "Iowa_strings/violin/violin_mf_076_E.flac"
giSmpPitch[204] = 76.072
giSmpLoopStart[204] = 0.71939
giSmpLoopEnd[204] = 1.74000
giSmpXfade[204] = 0.040
giSmpAttack[204] = 0.357
giSmpGain[204] = 1.000
gSSmpFile[205] = "Iowa_strings/violin/violin_mf_077_E.flac"
giSmpPitch[205] = 76.822
giSmpLoopStart[205] = 0.31995
giSmpLoopEnd[205] = 1.14000
giSmpXfade[205] = 0.040
giSmpAttack[205] = 0.106
giSmpGain[205] = 1.000
gSSmpFile[206] = "Iowa_strings/violin/violin_mf_078_E.flac"
giSmpPitch[206] = 78.131
giSmpLoopStart[206] = 0.90193
giSmpLoopEnd[206] = 1.92000
giSmpXfade[206] = 0.100
giSmpAttack[206] = 0.072
giSmpGain[206] = 1.000
gSSmpFile[207] = "Iowa_strings/violin/violin_mf_079_A.flac"
giSmpPitch[207] = 78.933
giSmpLoopStart[207] = 2.02145
giSmpLoopEnd[207] = 2.92000
giSmpXfade[207] = 0.060
giSmpAttack[207] = 0.086
giSmpGain[207] = 1.000
gSSmpFile[208] = "Iowa_strings/violin/violin_mf_080_E.flac"
giSmpPitch[208] = 80.073
giSmpLoopStart[208] = 0.45821
giSmpLoopEnd[208] = 1.40000
giSmpXfade[208] = 0.250
giSmpAttack[208] = 0.106
giSmpGain[208] = 1.000
gSSmpFile[209] = "Iowa_strings/violin/violin_mf_081_E.flac"
giSmpPitch[209] = 81.038
giSmpLoopStart[209] = 1.00122
giSmpLoopEnd[209] = 1.50000
giSmpXfade[209] = 0.040
giSmpAttack[209] = 0.595
giSmpGain[209] = 1.000
gSSmpFile[210] = "Iowa_strings/violin/violin_mf_082_E.flac"
giSmpPitch[210] = 81.994
giSmpLoopStart[210] = 1.74005
giSmpLoopEnd[210] = 2.92000
giSmpXfade[210] = 0.350
giSmpAttack[210] = 0.010
giSmpGain[210] = 1.000
gSSmpFile[211] = "Iowa_strings/violin/violin_mf_083_E.flac"
giSmpPitch[211] = 82.918
giSmpLoopStart[211] = 0.65871
giSmpLoopEnd[211] = 2.26000
giSmpXfade[211] = 0.040
giSmpAttack[211] = 0.002
giSmpGain[211] = 1.000
gSSmpFile[212] = "Iowa_strings/violin/violin_mf_084_A.flac"
giSmpPitch[212] = 83.806
giSmpLoopStart[212] = 1.14016
giSmpLoopEnd[212] = 1.70311
giSmpXfade[212] = 0.060
giSmpAttack[212] = 0.084
giSmpGain[212] = 1.000
gSSmpFile[213] = "Iowa_strings/violin/violin_mf_085_A.flac"
giSmpPitch[213] = 85.193
giSmpLoopStart[213] = 0.65934
giSmpLoopEnd[213] = 1.17048
giSmpXfade[213] = 0.060
giSmpAttack[213] = 0.341
giSmpGain[213] = 1.000
gSSmpFile[214] = "Iowa_strings/violin/violin_mf_086_A.flac"
giSmpPitch[214] = 86.125
giSmpLoopStart[214] = 1.06052
giSmpLoopEnd[214] = 1.70000
giSmpXfade[214] = 0.040
giSmpAttack[214] = 0.056
giSmpGain[214] = 1.000
gSSmpFile[215] = "Iowa_strings/violin/violin_mf_087_A.flac"
giSmpPitch[215] = 86.966
giSmpLoopStart[215] = 0.53889
giSmpLoopEnd[215] = 1.04000
giSmpXfade[215] = 0.040
giSmpAttack[215] = 0.028
giSmpGain[215] = 1.000
gSSmpFile[216] = "Iowa_strings/violin/violin_mf_088_A.flac"
giSmpPitch[216] = 88.109
giSmpLoopStart[216] = 1.32016
giSmpLoopEnd[216] = 1.78000
giSmpXfade[216] = 0.150
giSmpAttack[216] = 0.389
giSmpGain[216] = 1.000
gSSmpFile[217] = "Iowa_strings/violin/violin_mf_089_A.flac"
giSmpPitch[217] = 88.802
giSmpLoopStart[217] = 0.91896
giSmpLoopEnd[217] = 2.38000
giSmpXfade[217] = 0.040
giSmpAttack[217] = 0.495
giSmpGain[217] = 1.000
gSSmpFile[218] = "Iowa_strings/violin/violin_mf_090_A.flac"
giSmpPitch[218] = 90.158
giSmpLoopStart[218] = 1.11946
giSmpLoopEnd[218] = 2.24000
giSmpXfade[218] = 0.040
giSmpAttack[218] = 0.088
giSmpGain[218] = 1.000
gSSmpFile[219] = "Iowa_strings/violin/violin_mf_091_A.flac"
giSmpPitch[219] = 90.966
giSmpLoopStart[219] = 1.46091
giSmpLoopEnd[219] = 2.10000
giSmpXfade[219] = 0.040
giSmpAttack[219] = 0.182
giSmpGain[219] = 1.000
gSSmpFile[220] = "Iowa_strings/violin/violin_mf_092_A.flac"
giSmpPitch[220] = 92.058
giSmpLoopStart[220] = 1.13950
giSmpLoopEnd[220] = 2.50000
giSmpXfade[220] = 0.040
giSmpAttack[220] = 0.261
giSmpGain[220] = 1.000
gSSmpFile[221] = "Iowa_strings/violin/violin_mf_093_A.flac"
giSmpPitch[221] = 93.109
giSmpLoopStart[221] = 0.44050
giSmpLoopEnd[221] = 0.84000
giSmpXfade[221] = 0.040
giSmpAttack[221] = 0.108
giSmpGain[221] = 1.000
gSSmpFile[222] = "Iowa_strings/violin/violin_mf_094_A.flac"
giSmpPitch[222] = 94.285
giSmpLoopStart[222] = 1.09957
giSmpLoopEnd[222] = 2.00000
giSmpXfade[222] = 0.100
giSmpAttack[222] = 0.066
giSmpGain[222] = 1.000
gSSmpFile[223] = "Iowa_strings/violin/violin_mf_094_A.flac"
giSmpPitch[223] = 94.285
giSmpLoopStart[223] = 1.09957
giSmpLoopEnd[223] = 2.00000
giSmpXfade[223] = 0.100
giSmpAttack[223] = 0.066
giSmpGain[223] = 1.000
gSSmpFile[224] = "Iowa_strings/violin/violin_mf_096_E.flac"
giSmpPitch[224] = 96.035
giSmpLoopStart[224] = 1.24061
giSmpLoopEnd[224] = 1.74000
giSmpXfade[224] = 0.040
giSmpAttack[224] = 0.182
giSmpGain[224] = 1.000
gSSmpFile[225] = "Iowa_strings/violin/violin_mf_097_E.flac"
giSmpPitch[225] = 96.991
giSmpLoopStart[225] = 1.36023
giSmpLoopEnd[225] = 1.76000
giSmpXfade[225] = 0.040
giSmpAttack[225] = 0.042
giSmpGain[225] = 1.000
gSSmpFile[226] = "Iowa_strings/violin/violin_mf_098_E.flac"
giSmpPitch[226] = 98.164
giSmpLoopStart[226] = 1.36036
giSmpLoopEnd[226] = 2.02000
giSmpXfade[226] = 0.040
giSmpAttack[226] = 0.160
giSmpGain[226] = 1.000
gSSmpFile[227] = "Iowa_strings/violin/violin_mf_099_E.flac"
giSmpPitch[227] = 99.204
giSmpLoopStart[227] = 1.01998
giSmpLoopEnd[227] = 1.58000
giSmpXfade[227] = 0.100
giSmpAttack[227] = 0.008
giSmpGain[227] = 1.000
gSSmpFile[228] = "Iowa_strings/violin/violin_mf_100_E.flac"
giSmpPitch[228] = 100.147
giSmpLoopStart[228] = 0.31639
giSmpLoopEnd[228] = 0.89927
giSmpXfade[228] = 0.100
giSmpAttack[228] = 0.004
giSmpGain[228] = 1.000
gSSmpFile[311] = "Iowa_strings/violin/violin_ff_055_G.flac"
giSmpPitch[311] = 55.006
giSmpLoopStart[311] = 0.24605
giSmpLoopEnd[311] = 0.64000
giSmpXfade[311] = 0.150
giSmpAttack[311] = 0.000
giSmpGain[311] = 0.545
gSSmpFile[312] = "Iowa_strings/violin/violin_ff_056_G.flac"
giSmpPitch[312] = 55.934
giSmpLoopStart[312] = 0.33587
giSmpLoopEnd[312] = 0.76000
giSmpXfade[312] = 0.100
giSmpAttack[312] = 0.136
giSmpGain[312] = 1.000
gSSmpFile[313] = "Iowa_strings/violin/violin_ff_057_G.flac"
giSmpPitch[313] = 57.009
giSmpLoopStart[313] = 0.23551
giSmpLoopEnd[313] = 0.64000
giSmpXfade[313] = 0.040
giSmpAttack[313] = 0.064
giSmpGain[313] = 1.000
gSSmpFile[314] = "Iowa_strings/violin/violin_ff_058_G.flac"
giSmpPitch[314] = 57.815
giSmpLoopStart[314] = 0.24465
giSmpLoopEnd[314] = 0.94000
giSmpXfade[314] = 0.040
giSmpAttack[314] = 0.104
giSmpGain[314] = 1.000
gSSmpFile[315] = "Iowa_strings/violin/violin_ff_059_G.flac"
giSmpPitch[315] = 59.050
giSmpLoopStart[315] = 0.52295
giSmpLoopEnd[315] = 1.22000
giSmpXfade[315] = 0.040
giSmpAttack[315] = 0.192
giSmpGain[315] = 1.000
gSSmpFile[316] = "Iowa_strings/violin/violin_ff_060_G.flac"
giSmpPitch[316] = 59.873
giSmpLoopStart[316] = 0.30483
giSmpLoopEnd[316] = 0.90000
giSmpXfade[316] = 0.040
giSmpAttack[316] = 0.138
giSmpGain[316] = 1.000
gSSmpFile[317] = "Iowa_strings/violin/violin_ff_061_G.flac"
giSmpPitch[317] = 61.133
giSmpLoopStart[317] = 0.24522
giSmpLoopEnd[317] = 1.00000
giSmpXfade[317] = 0.060
giSmpAttack[317] = 0.082
giSmpGain[317] = 1.000
gSSmpFile[318] = "Iowa_strings/violin/violin_ff_062_D.flac"
giSmpPitch[318] = 62.063
giSmpLoopStart[318] = 0.34091
giSmpLoopEnd[318] = 0.82000
giSmpXfade[318] = 0.150
giSmpAttack[318] = 0.118
giSmpGain[318] = 1.000
gSSmpFile[319] = "Iowa_strings/violin/violin_ff_063_D.flac"
giSmpPitch[319] = 62.746
giSmpLoopStart[319] = 0.40406
giSmpLoopEnd[319] = 0.90000
giSmpXfade[319] = 0.150
giSmpAttack[319] = 0.140
giSmpGain[319] = 1.000
gSSmpFile[320] = "Iowa_strings/violin/violin_ff_064_D.flac"
giSmpPitch[320] = 64.009
giSmpLoopStart[320] = 0.24240
giSmpLoopEnd[320] = 0.76000
giSmpXfade[320] = 0.150
giSmpAttack[320] = 0.132
giSmpGain[320] = 1.000
gSSmpFile[321] = "Iowa_strings/violin/violin_ff_065_D.flac"
giSmpPitch[321] = 65.016
giSmpLoopStart[321] = 0.24147
giSmpLoopEnd[321] = 1.00000
giSmpXfade[321] = 0.150
giSmpAttack[321] = 0.092
giSmpGain[321] = 1.000
gSSmpFile[322] = "Iowa_strings/violin/violin_ff_066_D.flac"
giSmpPitch[322] = 66.222
giSmpLoopStart[322] = 0.28306
giSmpLoopEnd[322] = 1.00000
giSmpXfade[322] = 0.250
giSmpAttack[322] = 0.108
giSmpGain[322] = 1.000
gSSmpFile[323] = "Iowa_strings/violin/violin_ff_067_D.flac"
giSmpPitch[323] = 67.057
giSmpLoopStart[323] = 0.30379
giSmpLoopEnd[323] = 0.88000
giSmpXfade[323] = 0.040
giSmpAttack[323] = 0.094
giSmpGain[323] = 1.000
gSSmpFile[324] = "Iowa_strings/violin/violin_ff_068_D.flac"
giSmpPitch[324] = 68.303
giSmpLoopStart[324] = 0.23893
giSmpLoopEnd[324] = 1.38000
giSmpXfade[324] = 0.040
giSmpAttack[324] = 0.066
giSmpGain[324] = 1.000
gSSmpFile[325] = "Iowa_strings/violin/violin_ff_069_A.flac"
giSmpPitch[325] = 69.092
giSmpLoopStart[325] = 0.63732
giSmpLoopEnd[325] = 1.14000
giSmpXfade[325] = 0.150
giSmpAttack[325] = 0.509
giSmpGain[325] = 1.000
gSSmpFile[326] = "Iowa_strings/violin/violin_ff_070_A.flac"
giSmpPitch[326] = 69.874
giSmpLoopStart[326] = 0.86077
giSmpLoopEnd[326] = 1.46000
giSmpXfade[326] = 0.100
giSmpAttack[326] = 0.567
giSmpGain[326] = 1.000
gSSmpFile[327] = "Iowa_strings/violin/violin_ff_071_A.flac"
giSmpPitch[327] = 71.091
giSmpLoopStart[327] = 0.23912
giSmpLoopEnd[327] = 1.22000
giSmpXfade[327] = 0.040
giSmpAttack[327] = 0.040
giSmpGain[327] = 1.000
gSSmpFile[328] = "Iowa_strings/violin/violin_ff_072_A.flac"
giSmpPitch[328] = 72.080
giSmpLoopStart[328] = 0.72224
giSmpLoopEnd[328] = 1.84000
giSmpXfade[328] = 0.100
giSmpAttack[328] = 0.040
giSmpGain[328] = 1.000
gSSmpFile[329] = "Iowa_strings/violin/violin_ff_073_A.flac"
giSmpPitch[329] = 73.308
giSmpLoopStart[329] = 0.56134
giSmpLoopEnd[329] = 1.36000
giSmpXfade[329] = 0.250
giSmpAttack[329] = 0.022
giSmpGain[329] = 1.000
gSSmpFile[330] = "Iowa_strings/violin/violin_ff_074_A.flac"
giSmpPitch[330] = 74.042
giSmpLoopStart[330] = 0.40166
giSmpLoopEnd[330] = 1.40000
giSmpXfade[330] = 0.040
giSmpAttack[330] = 0.024
giSmpGain[330] = 1.000
gSSmpFile[331] = "Iowa_strings/violin/violin_ff_075_A.flac"
giSmpPitch[331] = 75.009
giSmpLoopStart[331] = 0.74141
giSmpLoopEnd[331] = 1.20000
giSmpXfade[331] = 0.040
giSmpAttack[331] = 0.026
giSmpGain[331] = 1.000
gSSmpFile[332] = "Iowa_strings/violin/violin_ff_076_E.flac"
giSmpPitch[332] = 76.113
giSmpLoopStart[332] = 0.63787
giSmpLoopEnd[332] = 1.08000
giSmpXfade[332] = 0.060
giSmpAttack[332] = 0.493
giSmpGain[332] = 1.000
gSSmpFile[333] = "Iowa_strings/violin/violin_ff_077_A.flac"
giSmpPitch[333] = 76.958
giSmpLoopStart[333] = 0.50465
giSmpLoopEnd[333] = 0.96499
giSmpXfade[333] = 0.060
giSmpAttack[333] = 0.305
giSmpGain[333] = 1.000
gSSmpFile[334] = "Iowa_strings/violin/violin_ff_078_A.flac"
giSmpPitch[334] = 78.205
giSmpLoopStart[334] = 0.23803
giSmpLoopEnd[334] = 1.02000
giSmpXfade[334] = 0.040
giSmpAttack[334] = 0.090
giSmpGain[334] = 1.000
gSSmpFile[335] = "Iowa_strings/violin/violin_ff_079_A.flac"
giSmpPitch[335] = 78.968
giSmpLoopStart[335] = 0.86188
giSmpLoopEnd[335] = 1.26000
giSmpXfade[335] = 0.150
giSmpAttack[335] = 0.601
giSmpGain[335] = 1.000
gSSmpFile[336] = "Iowa_strings/violin/violin_ff_080_A.flac"
giSmpPitch[336] = 80.064
giSmpLoopStart[336] = 0.82154
giSmpLoopEnd[336] = 1.42000
giSmpXfade[336] = 0.040
giSmpAttack[336] = 0.046
giSmpGain[336] = 1.000
gSSmpFile[337] = "Iowa_strings/violin/violin_ff_081_A.flac"
giSmpPitch[337] = 81.076
giSmpLoopStart[337] = 0.29912
giSmpLoopEnd[337] = 0.98000
giSmpXfade[337] = 0.040
giSmpAttack[337] = 0.070
giSmpGain[337] = 1.000
gSSmpFile[338] = "Iowa_strings/violin/violin_ff_083_A.flac"
giSmpPitch[338] = 82.937
giSmpLoopStart[338] = 0.52061
giSmpLoopEnd[338] = 0.92000
giSmpXfade[338] = 0.100
giSmpAttack[338] = 0.062
giSmpGain[338] = 1.000
gSSmpFile[339] = "Iowa_strings/violin/violin_ff_083_A.flac"
giSmpPitch[339] = 82.937
giSmpLoopStart[339] = 0.52061
giSmpLoopEnd[339] = 0.92000
giSmpXfade[339] = 0.100
giSmpAttack[339] = 0.062
giSmpGain[339] = 1.000
gSSmpFile[340] = "Iowa_strings/violin/violin_ff_084_E.flac"
giSmpPitch[340] = 84.068
giSmpLoopStart[340] = 2.16120
giSmpLoopEnd[340] = 2.90000
giSmpXfade[340] = 0.040
giSmpAttack[340] = 0.092
giSmpGain[340] = 1.000
gSSmpFile[341] = "Iowa_strings/violin/violin_ff_085_E.flac"
giSmpPitch[341] = 85.142
giSmpLoopStart[341] = 1.50107
giSmpLoopEnd[341] = 2.12000
giSmpXfade[341] = 0.040
giSmpAttack[341] = 0.058
giSmpGain[341] = 1.000
gSSmpFile[342] = "Iowa_strings/violin/violin_ff_085_E.flac"
giSmpPitch[342] = 85.142
giSmpLoopStart[342] = 1.50107
giSmpLoopEnd[342] = 2.12000
giSmpXfade[342] = 0.040
giSmpAttack[342] = 0.058
giSmpGain[342] = 1.000
gSSmpFile[343] = "Iowa_strings/violin/violin_ff_087_A.flac"
giSmpPitch[343] = 87.030
giSmpLoopStart[343] = 0.70075
giSmpLoopEnd[343] = 1.16000
giSmpXfade[343] = 0.040
giSmpAttack[343] = 0.257
giSmpGain[343] = 1.000
gSSmpFile[344] = "Iowa_strings/violin/violin_ff_088_E.flac"
giSmpPitch[344] = 88.156
giSmpLoopStart[344] = 0.88005
giSmpLoopEnd[344] = 1.58000
giSmpXfade[344] = 0.040
giSmpAttack[344] = 0.788
giSmpGain[344] = 1.000
gSSmpFile[345] = "Iowa_strings/violin/violin_ff_089_E.flac"
giSmpPitch[345] = 88.900
giSmpLoopStart[345] = 0.28052
giSmpLoopEnd[345] = 0.96000
giSmpXfade[345] = 0.060
giSmpAttack[345] = 0.048
giSmpGain[345] = 1.000
gSSmpFile[346] = "Iowa_strings/violin/violin_ff_090_E.flac"
giSmpPitch[346] = 90.232
giSmpLoopStart[346] = 1.04007
giSmpLoopEnd[346] = 1.92000
giSmpXfade[346] = 0.060
giSmpAttack[346] = 0.433
giSmpGain[346] = 1.000
gSSmpFile[347] = "Iowa_strings/violin/violin_ff_091_E.flac"
giSmpPitch[347] = 91.106
giSmpLoopStart[347] = 0.81937
giSmpLoopEnd[347] = 1.40000
giSmpXfade[347] = 0.040
giSmpAttack[347] = 0.453
giSmpGain[347] = 1.000
gSSmpFile[348] = "Iowa_strings/violin/violin_ff_092_E.flac"
giSmpPitch[348] = 91.902
giSmpLoopStart[348] = 1.27939
giSmpLoopEnd[348] = 2.18000
giSmpXfade[348] = 0.040
giSmpAttack[348] = 0.018
giSmpGain[348] = 1.000
gSSmpFile[349] = "Iowa_strings/violin/violin_ff_093_E.flac"
giSmpPitch[349] = 92.985
giSmpLoopStart[349] = 0.71971
giSmpLoopEnd[349] = 1.22000
giSmpXfade[349] = 0.040
giSmpAttack[349] = 0.082
giSmpGain[349] = 1.000
gSSmpFile[350] = "Iowa_strings/violin/violin_ff_094_E.flac"
giSmpPitch[350] = 93.969
giSmpLoopStart[350] = 0.92279
giSmpLoopEnd[350] = 1.60392
giSmpXfade[350] = 0.100
giSmpAttack[350] = 0.629
giSmpGain[350] = 1.000
gSSmpFile[351] = "Iowa_strings/violin/violin_ff_095_E.flac"
giSmpPitch[351] = 95.239
giSmpLoopStart[351] = 1.71955
giSmpLoopEnd[351] = 2.22000
giSmpXfade[351] = 0.150
giSmpAttack[351] = 0.471
giSmpGain[351] = 1.000
gSSmpFile[352] = "Iowa_strings/violin/violin_ff_095_E.flac"
giSmpPitch[352] = 95.239
giSmpLoopStart[352] = 1.71955
giSmpLoopEnd[352] = 2.22000
giSmpXfade[352] = 0.150
giSmpAttack[352] = 0.471
giSmpGain[352] = 1.000
gSSmpFile[353] = "Iowa_strings/violin/violin_ff_095_E.flac"
giSmpPitch[353] = 95.239
giSmpLoopStart[353] = 1.71955
giSmpLoopEnd[353] = 2.22000
giSmpXfade[353] = 0.150
giSmpAttack[353] = 0.471
giSmpGain[353] = 1.000
gSSmpFile[354] = "Iowa_strings/violin/violin_ff_098_E.flac"
giSmpPitch[354] = 98.105
giSmpLoopStart[354] = 0.24039
giSmpLoopEnd[354] = 0.68000
giSmpXfade[354] = 0.040
giSmpAttack[354] = 0.008
giSmpGain[354] = 1.000
gSSmpFile[355] = "Iowa_strings/violin/violin_ff_098_E.flac"
giSmpPitch[355] = 98.105
giSmpLoopStart[355] = 0.24039
giSmpLoopEnd[355] = 0.68000
giSmpXfade[355] = 0.040
giSmpAttack[355] = 0.008
giSmpGain[355] = 1.000
gSSmpFile[356] = "Iowa_strings/violin/violin_ff_098_E.flac"
giSmpPitch[356] = 98.105
giSmpLoopStart[356] = 0.24039
giSmpLoopEnd[356] = 0.68000
giSmpXfade[356] = 0.040
giSmpAttack[356] = 0.008
giSmpGain[356] = 1.000
gSSmpFile[432] = "Iowa_strings/viola/viola_pp_048_C.flac"
giSmpPitch[432] = 47.961
giSmpLoopStart[432] = 0.60537
giSmpLoopEnd[432] = 1.40000
giSmpXfade[432] = 0.350
giSmpAttack[432] = 0.220
giSmpGain[432] = 1.000
gSSmpFile[433] = "Iowa_strings/viola/viola_pp_049_C.flac"
giSmpPitch[433] = 48.660
giSmpLoopStart[433] = 1.00510
giSmpLoopEnd[433] = 1.42000
giSmpXfade[433] = 0.150
giSmpAttack[433] = 0.792
giSmpGain[433] = 1.000
gSSmpFile[434] = "Iowa_strings/viola/viola_pp_050_C.flac"
giSmpPitch[434] = 49.918
giSmpLoopStart[434] = 0.72748
giSmpLoopEnd[434] = 1.50000
giSmpXfade[434] = 0.150
giSmpAttack[434] = 0.413
giSmpGain[434] = 1.000
gSSmpFile[435] = "Iowa_strings/viola/viola_pp_051_C.flac"
giSmpPitch[435] = 50.986
giSmpLoopStart[435] = 0.86891
giSmpLoopEnd[435] = 1.74000
giSmpXfade[435] = 0.350
giSmpAttack[435] = 0.647
giSmpGain[435] = 1.000
gSSmpFile[436] = "Iowa_strings/viola/viola_pp_052_C.flac"
giSmpPitch[436] = 51.824
giSmpLoopStart[436] = 0.62317
giSmpLoopEnd[436] = 1.12000
giSmpXfade[436] = 0.040
giSmpAttack[436] = 0.517
giSmpGain[436] = 1.000
gSSmpFile[437] = "Iowa_strings/viola/viola_pp_053_C.flac"
giSmpPitch[437] = 52.870
giSmpLoopStart[437] = 0.83215
giSmpLoopEnd[437] = 1.26000
giSmpXfade[437] = 0.150
giSmpAttack[437] = 0.607
giSmpGain[437] = 1.000
gSSmpFile[438] = "Iowa_strings/viola/viola_pp_054_C.flac"
giSmpPitch[438] = 53.921
giSmpLoopStart[438] = 1.80390
giSmpLoopEnd[438] = 2.22000
giSmpXfade[438] = 0.150
giSmpAttack[438] = 0.714
giSmpGain[438] = 1.000
gSSmpFile[439] = "Iowa_strings/viola/viola_pp_055_G.flac"
giSmpPitch[439] = 54.978
giSmpLoopStart[439] = 0.48429
giSmpLoopEnd[439] = 0.90000
giSmpXfade[439] = 0.150
giSmpAttack[439] = 0.345
giSmpGain[439] = 1.000
gSSmpFile[440] = "Iowa_strings/viola/viola_pp_056_C.flac"
giSmpPitch[440] = 55.830
giSmpLoopStart[440] = 1.00367
giSmpLoopEnd[440] = 1.46000
giSmpXfade[440] = 0.150
giSmpAttack[440] = 0.485
giSmpGain[440] = 1.000
gSSmpFile[441] = "Iowa_strings/viola/viola_pp_057_G.flac"
giSmpPitch[441] = 56.970
giSmpLoopStart[441] = 0.74673
giSmpLoopEnd[441] = 1.32000
giSmpXfade[441] = 0.250
giSmpAttack[441] = 0.479
giSmpGain[441] = 1.000
gSSmpFile[442] = "Iowa_strings/viola/viola_pp_058_G.flac"
giSmpPitch[442] = 58.008
giSmpLoopStart[442] = 0.76401
giSmpLoopEnd[442] = 1.24000
giSmpXfade[442] = 0.150
giSmpAttack[442] = 0.321
giSmpGain[442] = 1.000
gSSmpFile[443] = "Iowa_strings/viola/viola_pp_059_G.flac"
giSmpPitch[443] = 59.010
giSmpLoopStart[443] = 0.88100
giSmpLoopEnd[443] = 1.56000
giSmpXfade[443] = 0.250
giSmpAttack[443] = 0.429
giSmpGain[443] = 1.000
gSSmpFile[444] = "Iowa_strings/viola/viola_pp_060_G.flac"
giSmpPitch[444] = 59.924
giSmpLoopStart[444] = 0.80227
giSmpLoopEnd[444] = 1.34000
giSmpXfade[444] = 0.150
giSmpAttack[444] = 0.439
giSmpGain[444] = 1.000
gSSmpFile[445] = "Iowa_strings/viola/viola_pp_061_G.flac"
giSmpPitch[445] = 60.774
giSmpLoopStart[445] = 1.10515
giSmpLoopEnd[445] = 1.50000
giSmpXfade[445] = 0.150
giSmpAttack[445] = 0.391
giSmpGain[445] = 1.000
gSSmpFile[446] = "Iowa_strings/viola/viola_pp_062_G.flac"
giSmpPitch[446] = 61.921
giSmpLoopStart[446] = 0.81544
giSmpLoopEnd[446] = 1.50000
giSmpXfade[446] = 0.250
giSmpAttack[446] = 0.535
giSmpGain[446] = 1.000
gSSmpFile[447] = "Iowa_strings/viola/viola_pp_063_D.flac"
giSmpPitch[447] = 62.923
giSmpLoopStart[447] = 0.92166
giSmpLoopEnd[447] = 1.94000
giSmpXfade[447] = 0.250
giSmpAttack[447] = 0.824
giSmpGain[447] = 1.000
gSSmpFile[448] = "Iowa_strings/viola/viola_pp_064_D.flac"
giSmpPitch[448] = 63.874
giSmpLoopStart[448] = 0.68240
giSmpLoopEnd[448] = 1.08000
giSmpXfade[448] = 0.150
giSmpAttack[448] = 0.383
giSmpGain[448] = 1.000
gSSmpFile[449] = "Iowa_strings/viola/viola_pp_065_D.flac"
giSmpPitch[449] = 64.904
giSmpLoopStart[449] = 1.14170
giSmpLoopEnd[449] = 1.72000
giSmpXfade[449] = 0.250
giSmpAttack[449] = 0.605
giSmpGain[449] = 1.000
gSSmpFile[450] = "Iowa_strings/viola/viola_pp_066_G.flac"
giSmpPitch[450] = 66.003
giSmpLoopStart[450] = 1.10088
giSmpLoopEnd[450] = 1.74000
giSmpXfade[450] = 0.250
giSmpAttack[450] = 0.611
giSmpGain[450] = 1.000
gSSmpFile[451] = "Iowa_strings/viola/viola_pp_067_D.flac"
giSmpPitch[451] = 66.910
giSmpLoopStart[451] = 0.82263
giSmpLoopEnd[451] = 1.46000
giSmpXfade[451] = 0.250
giSmpAttack[451] = 0.433
giSmpGain[451] = 1.000
gSSmpFile[452] = "Iowa_strings/viola/viola_pp_068_D.flac"
giSmpPitch[452] = 67.907
giSmpLoopStart[452] = 1.23882
giSmpLoopEnd[452] = 1.66000
giSmpXfade[452] = 0.150
giSmpAttack[452] = 0.790
giSmpGain[452] = 1.000
gSSmpFile[453] = "Iowa_strings/viola/viola_pp_069_D.flac"
giSmpPitch[453] = 69.004
giSmpLoopStart[453] = 0.70204
giSmpLoopEnd[453] = 1.52000
giSmpXfade[453] = 0.350
giSmpAttack[453] = 0.541
giSmpGain[453] = 1.000
gSSmpFile[454] = "Iowa_strings/viola/viola_pp_070_A.flac"
giSmpPitch[454] = 69.927
giSmpLoopStart[454] = 0.88134
giSmpLoopEnd[454] = 1.32000
giSmpXfade[454] = 0.150
giSmpAttack[454] = 0.341
giSmpGain[454] = 1.000
gSSmpFile[455] = "Iowa_strings/viola/viola_pp_071_A.flac"
giSmpPitch[455] = 70.936
giSmpLoopStart[455] = 1.38172
giSmpLoopEnd[455] = 1.80000
giSmpXfade[455] = 0.150
giSmpAttack[455] = 0.513
giSmpGain[455] = 1.000
gSSmpFile[456] = "Iowa_strings/viola/viola_pp_072_A.flac"
giSmpPitch[456] = 72.018
giSmpLoopStart[456] = 0.82023
giSmpLoopEnd[456] = 1.28000
giSmpXfade[456] = 0.040
giSmpAttack[456] = 0.613
giSmpGain[456] = 1.000
gSSmpFile[457] = "Iowa_strings/viola/viola_pp_073_A.flac"
giSmpPitch[457] = 72.941
giSmpLoopStart[457] = 1.20082
giSmpLoopEnd[457] = 1.72000
giSmpXfade[457] = 0.150
giSmpAttack[457] = 0.595
giSmpGain[457] = 1.000
gSSmpFile[458] = "Iowa_strings/viola/viola_pp_074_A.flac"
giSmpPitch[458] = 74.056
giSmpLoopStart[458] = 0.98204
giSmpLoopEnd[458] = 1.56000
giSmpXfade[458] = 0.040
giSmpAttack[458] = 0.609
giSmpGain[458] = 1.000
gSSmpFile[459] = "Iowa_strings/viola/viola_pp_075_A.flac"
giSmpPitch[459] = 75.130
giSmpLoopStart[459] = 1.11977
giSmpLoopEnd[459] = 1.70000
giSmpXfade[459] = 0.250
giSmpAttack[459] = 0.355
giSmpGain[459] = 1.000
gSSmpFile[460] = "Iowa_strings/viola/viola_pp_076_A.flac"
giSmpPitch[460] = 76.186
giSmpLoopStart[460] = 1.58104
giSmpLoopEnd[460] = 2.12000
giSmpXfade[460] = 0.150
giSmpAttack[460] = 0.237
giSmpGain[460] = 1.000
gSSmpFile[461] = "Iowa_strings/viola/viola_pp_077_A.flac"
giSmpPitch[461] = 77.145
giSmpLoopStart[461] = 1.79991
giSmpLoopEnd[461] = 2.20000
giSmpXfade[461] = 0.150
giSmpAttack[461] = 0.730
giSmpGain[461] = 1.000
gSSmpFile[462] = "Iowa_strings/viola/viola_pp_078_A.flac"
giSmpPitch[462] = 78.209
giSmpLoopStart[462] = 1.79982
giSmpLoopEnd[462] = 2.46000
giSmpXfade[462] = 0.150
giSmpAttack[462] = 1.183
giSmpGain[462] = 1.000
gSSmpFile[463] = "Iowa_strings/viola/viola_pp_079_D.flac"
giSmpPitch[463] = 78.899
giSmpLoopStart[463] = 1.24063
giSmpLoopEnd[463] = 1.70000
giSmpXfade[463] = 0.060
giSmpAttack[463] = 0.251
giSmpGain[463] = 1.000
gSSmpFile[464] = "Iowa_strings/viola/viola_pp_080_A.flac"
giSmpPitch[464] = 80.308
giSmpLoopStart[464] = 1.11973
giSmpLoopEnd[464] = 1.80000
giSmpXfade[464] = 0.250
giSmpAttack[464] = 0.487
giSmpGain[464] = 1.000
gSSmpFile[465] = "Iowa_strings/viola/viola_pp_081_A.flac"
giSmpPitch[465] = 81.127
giSmpLoopStart[465] = 1.25839
giSmpLoopEnd[465] = 2.18000
giSmpXfade[465] = 0.150
giSmpAttack[465] = 0.473
giSmpGain[465] = 1.000
gSSmpFile[466] = "Iowa_strings/viola/viola_pp_082_D.flac"
giSmpPitch[466] = 81.943
giSmpLoopStart[466] = 0.82156
giSmpLoopEnd[466] = 1.80000
giSmpXfade[466] = 0.350
giSmpAttack[466] = 0.549
giSmpGain[466] = 1.000
gSSmpFile[467] = "Iowa_strings/viola/viola_pp_082_A.flac"
giSmpPitch[467] = 82.273
giSmpLoopStart[467] = 1.10159
giSmpLoopEnd[467] = 1.54000
giSmpXfade[467] = 0.150
giSmpAttack[467] = 0.549
giSmpGain[467] = 1.000
gSSmpFile[468] = "Iowa_strings/viola/viola_pp_085_D.flac"
giSmpPitch[468] = 85.203
giSmpLoopStart[468] = 0.71948
giSmpLoopEnd[468] = 1.28000
giSmpXfade[468] = 0.040
giSmpAttack[468] = 0.439
giSmpGain[468] = 1.000
gSSmpFile[469] = "Iowa_strings/viola/viola_pp_085_D.flac"
giSmpPitch[469] = 85.203
giSmpLoopStart[469] = 0.71948
giSmpLoopEnd[469] = 1.28000
giSmpXfade[469] = 0.040
giSmpAttack[469] = 0.439
giSmpGain[469] = 1.000
gSSmpFile[470] = "Iowa_strings/viola/viola_pp_086_D.flac"
giSmpPitch[470] = 86.117
giSmpLoopStart[470] = 1.68066
giSmpLoopEnd[470] = 2.26000
giSmpXfade[470] = 0.040
giSmpAttack[470] = 0.575
giSmpGain[470] = 1.000
gSSmpFile[471] = "Iowa_strings/viola/viola_pp_087_A.flac"
giSmpPitch[471] = 87.281
giSmpLoopStart[471] = 1.47950
giSmpLoopEnd[471] = 1.98000
giSmpXfade[471] = 0.040
giSmpAttack[471] = 0.427
giSmpGain[471] = 1.000
gSSmpFile[472] = "Iowa_strings/viola/viola_pp_088_A.flac"
giSmpPitch[472] = 88.109
giSmpLoopStart[472] = 0.60102
giSmpLoopEnd[472] = 1.08000
giSmpXfade[472] = 0.040
giSmpAttack[472] = 0.417
giSmpGain[472] = 1.000
gSSmpFile[473] = "Iowa_strings/viola/viola_pp_089_A.flac"
giSmpPitch[473] = 88.842
giSmpLoopStart[473] = 1.13907
giSmpLoopEnd[473] = 1.72000
giSmpXfade[473] = 0.100
giSmpAttack[473] = 0.577
giSmpGain[473] = 1.000
gSSmpFile[474] = "Iowa_strings/viola/viola_pp_090_A.flac"
giSmpPitch[474] = 89.932
giSmpLoopStart[474] = 1.53939
giSmpLoopEnd[474] = 2.04000
giSmpXfade[474] = 0.040
giSmpAttack[474] = 0.495
giSmpGain[474] = 1.000
gSSmpFile[475] = "Iowa_strings/viola/viola_pp_091_A.flac"
giSmpPitch[475] = 90.916
giSmpLoopStart[475] = 1.25932
giSmpLoopEnd[475] = 1.68000
giSmpXfade[475] = 0.150
giSmpAttack[475] = 0.573
giSmpGain[475] = 1.000
gSSmpFile[476] = "Iowa_strings/viola/viola_pp_093_A.flac"
giSmpPitch[476] = 92.893
giSmpLoopStart[476] = 1.56014
giSmpLoopEnd[476] = 2.06000
giSmpXfade[476] = 0.100
giSmpAttack[476] = 0.706
giSmpGain[476] = 1.000
gSSmpFile[477] = "Iowa_strings/viola/viola_pp_093_A.flac"
giSmpPitch[477] = 92.893
giSmpLoopStart[477] = 1.56014
giSmpLoopEnd[477] = 2.06000
giSmpXfade[477] = 0.100
giSmpAttack[477] = 0.706
giSmpGain[477] = 1.000
gSSmpFile[560] = "Iowa_strings/viola/viola_mf_048_C.flac"
giSmpPitch[560] = 47.967
giSmpLoopStart[560] = 0.64737
giSmpLoopEnd[560] = 1.28000
giSmpXfade[560] = 0.250
giSmpAttack[560] = 0.277
giSmpGain[560] = 1.000
gSSmpFile[561] = "Iowa_strings/viola/viola_mf_049_C.flac"
giSmpPitch[561] = 48.768
giSmpLoopStart[561] = 0.54537
giSmpLoopEnd[561] = 1.40000
giSmpXfade[561] = 0.350
giSmpAttack[561] = 0.359
giSmpGain[561] = 1.000
gSSmpFile[562] = "Iowa_strings/viola/viola_mf_050_C.flac"
giSmpPitch[562] = 49.697
giSmpLoopStart[562] = 0.54395
giSmpLoopEnd[562] = 1.40000
giSmpXfade[562] = 0.350
giSmpAttack[562] = 0.249
giSmpGain[562] = 1.000
gSSmpFile[563] = "Iowa_strings/viola/viola_mf_051_C.flac"
giSmpPitch[563] = 50.514
giSmpLoopStart[563] = 0.66653
giSmpLoopEnd[563] = 1.60000
giSmpXfade[563] = 0.100
giSmpAttack[563] = 0.425
giSmpGain[563] = 1.000
gSSmpFile[564] = "Iowa_strings/viola/viola_mf_052_C.flac"
giSmpPitch[564] = 51.683
giSmpLoopStart[564] = 0.74039
giSmpLoopEnd[564] = 1.46000
giSmpXfade[564] = 0.250
giSmpAttack[564] = 0.459
giSmpGain[564] = 1.000
gSSmpFile[565] = "Iowa_strings/viola/viola_mf_053_C.flac"
giSmpPitch[565] = 52.786
giSmpLoopStart[565] = 0.88474
giSmpLoopEnd[565] = 1.78000
giSmpXfade[565] = 0.350
giSmpAttack[565] = 0.569
giSmpGain[565] = 1.000
gSSmpFile[566] = "Iowa_strings/viola/viola_mf_054_C.flac"
giSmpPitch[566] = 53.639
giSmpLoopStart[566] = 0.89834
giSmpLoopEnd[566] = 1.48000
giSmpXfade[566] = 0.250
giSmpAttack[566] = 0.367
giSmpGain[566] = 1.000
gSSmpFile[567] = "Iowa_strings/viola/viola_mf_055_G.flac"
giSmpPitch[567] = 54.988
giSmpLoopStart[567] = 0.60535
giSmpLoopEnd[567] = 1.44000
giSmpXfade[567] = 0.350
giSmpAttack[567] = 0.088
giSmpGain[567] = 0.288
gSSmpFile[568] = "Iowa_strings/viola/viola_mf_056_G.flac"
giSmpPitch[568] = 55.954
giSmpLoopStart[568] = 0.59338
giSmpLoopEnd[568] = 1.36000
giSmpXfade[568] = 0.250
giSmpAttack[568] = 0.291
giSmpGain[568] = 1.000
gSSmpFile[569] = "Iowa_strings/viola/viola_mf_057_G.flac"
giSmpPitch[569] = 56.873
giSmpLoopStart[569] = 0.53510
giSmpLoopEnd[569] = 1.54000
giSmpXfade[569] = 0.350
giSmpAttack[569] = 0.323
giSmpGain[569] = 1.000
gSSmpFile[570] = "Iowa_strings/viola/viola_mf_058_G.flac"
giSmpPitch[570] = 57.979
giSmpLoopStart[570] = 0.61748
giSmpLoopEnd[570] = 1.34000
giSmpXfade[570] = 0.250
giSmpAttack[570] = 0.459
giSmpGain[570] = 1.000
gSSmpFile[571] = "Iowa_strings/viola/viola_mf_059_G.flac"
giSmpPitch[571] = 58.850
giSmpLoopStart[571] = 0.59431
giSmpLoopEnd[571] = 1.50000
giSmpXfade[571] = 0.350
giSmpAttack[571] = 0.449
giSmpGain[571] = 1.000
gSSmpFile[572] = "Iowa_strings/viola/viola_mf_060_G.flac"
giSmpPitch[572] = 59.918
giSmpLoopStart[572] = 0.68488
giSmpLoopEnd[572] = 1.78000
giSmpXfade[572] = 0.350
giSmpAttack[572] = 0.581
giSmpGain[572] = 1.000
gSSmpFile[573] = "Iowa_strings/viola/viola_mf_061_G.flac"
giSmpPitch[573] = 61.083
giSmpLoopStart[573] = 0.55800
giSmpLoopEnd[573] = 1.54000
giSmpXfade[573] = 0.060
giSmpAttack[573] = 0.445
giSmpGain[573] = 1.000
gSSmpFile[574] = "Iowa_strings/viola/viola_mf_062_D.flac"
giSmpPitch[574] = 62.011
giSmpLoopStart[574] = 0.53494
giSmpLoopEnd[574] = 1.62000
giSmpXfade[574] = 0.350
giSmpAttack[574] = 0.381
giSmpGain[574] = 1.000
gSSmpFile[575] = "Iowa_strings/viola/viola_mf_063_D.flac"
giSmpPitch[575] = 62.897
giSmpLoopStart[575] = 0.63859
giSmpLoopEnd[575] = 1.70000
giSmpXfade[575] = 0.350
giSmpAttack[575] = 0.393
giSmpGain[575] = 1.000
gSSmpFile[576] = "Iowa_strings/viola/viola_mf_064_D.flac"
giSmpPitch[576] = 63.991
giSmpLoopStart[576] = 0.85635
giSmpLoopEnd[576] = 1.78000
giSmpXfade[576] = 0.350
giSmpAttack[576] = 0.507
giSmpGain[576] = 1.000
gSSmpFile[577] = "Iowa_strings/viola/viola_mf_065_D.flac"
giSmpPitch[577] = 64.878
giSmpLoopStart[577] = 0.96073
giSmpLoopEnd[577] = 1.80000
giSmpXfade[577] = 0.150
giSmpAttack[577] = 0.449
giSmpGain[577] = 1.000
gSSmpFile[578] = "Iowa_strings/viola/viola_mf_066_D.flac"
giSmpPitch[578] = 65.955
giSmpLoopStart[578] = 0.73846
giSmpLoopEnd[578] = 1.98000
giSmpXfade[578] = 0.350
giSmpAttack[578] = 0.411
giSmpGain[578] = 1.000
gSSmpFile[579] = "Iowa_strings/viola/viola_mf_067_D.flac"
giSmpPitch[579] = 66.959
giSmpLoopStart[579] = 0.86252
giSmpLoopEnd[579] = 1.66000
giSmpXfade[579] = 0.350
giSmpAttack[579] = 0.355
giSmpGain[579] = 1.000
gSSmpFile[580] = "Iowa_strings/viola/viola_mf_068_D.flac"
giSmpPitch[580] = 67.904
giSmpLoopStart[580] = 1.09732
giSmpLoopEnd[580] = 1.80000
giSmpXfade[580] = 0.250
giSmpAttack[580] = 0.475
giSmpGain[580] = 1.000
gSSmpFile[581] = "Iowa_strings/viola/viola_mf_069_A.flac"
giSmpPitch[581] = 69.066
giSmpLoopStart[581] = 0.61717
giSmpLoopEnd[581] = 1.90000
giSmpXfade[581] = 0.350
giSmpAttack[581] = 0.433
giSmpGain[581] = 1.000
gSSmpFile[582] = "Iowa_strings/viola/viola_mf_070_A.flac"
giSmpPitch[582] = 69.884
giSmpLoopStart[582] = 0.57803
giSmpLoopEnd[582] = 2.06000
giSmpXfade[582] = 0.100
giSmpAttack[582] = 0.465
giSmpGain[582] = 1.000
gSSmpFile[583] = "Iowa_strings/viola/viola_mf_071_A.flac"
giSmpPitch[583] = 70.924
giSmpLoopStart[583] = 0.75780
giSmpLoopEnd[583] = 2.08000
giSmpXfade[583] = 0.100
giSmpAttack[583] = 0.421
giSmpGain[583] = 1.000
gSSmpFile[584] = "Iowa_strings/viola/viola_mf_072_A.flac"
giSmpPitch[584] = 71.886
giSmpLoopStart[584] = 0.94274
giSmpLoopEnd[584] = 1.80000
giSmpXfade[584] = 0.040
giSmpAttack[584] = 0.567
giSmpGain[584] = 1.000
gSSmpFile[585] = "Iowa_strings/viola/viola_mf_073_A.flac"
giSmpPitch[585] = 72.912
giSmpLoopStart[585] = 0.93868
giSmpLoopEnd[585] = 2.38000
giSmpXfade[585] = 0.040
giSmpAttack[585] = 0.405
giSmpGain[585] = 1.000
gSSmpFile[586] = "Iowa_strings/viola/viola_mf_074_A.flac"
giSmpPitch[586] = 73.988
giSmpLoopStart[586] = 1.17980
giSmpLoopEnd[586] = 1.96000
giSmpXfade[586] = 0.250
giSmpAttack[586] = 0.774
giSmpGain[586] = 1.000
gSSmpFile[587] = "Iowa_strings/viola/viola_mf_075_A.flac"
giSmpPitch[587] = 74.932
giSmpLoopStart[587] = 0.71873
giSmpLoopEnd[587] = 2.42000
giSmpXfade[587] = 0.250
giSmpAttack[587] = 0.403
giSmpGain[587] = 1.000
gSSmpFile[588] = "Iowa_strings/viola/viola_mf_076_A.flac"
giSmpPitch[588] = 75.815
giSmpLoopStart[588] = 1.05880
giSmpLoopEnd[588] = 2.24000
giSmpXfade[588] = 0.350
giSmpAttack[588] = 0.417
giSmpGain[588] = 1.000
gSSmpFile[589] = "Iowa_strings/viola/viola_mf_077_A.flac"
giSmpPitch[589] = 77.103
giSmpLoopStart[589] = 1.44057
giSmpLoopEnd[589] = 2.16000
giSmpXfade[589] = 0.250
giSmpAttack[589] = 0.429
giSmpGain[589] = 1.000
gSSmpFile[590] = "Iowa_strings/viola/viola_mf_078_A.flac"
giSmpPitch[590] = 78.197
giSmpLoopStart[590] = 0.97812
giSmpLoopEnd[590] = 2.26000
giSmpXfade[590] = 0.040
giSmpAttack[590] = 0.647
giSmpGain[590] = 1.000
gSSmpFile[591] = "Iowa_strings/viola/viola_mf_079_A.flac"
giSmpPitch[591] = 79.077
giSmpLoopStart[591] = 0.61923
giSmpLoopEnd[591] = 1.44000
giSmpXfade[591] = 0.040
giSmpAttack[591] = 0.423
giSmpGain[591] = 1.000
gSSmpFile[592] = "Iowa_strings/viola/viola_mf_080_A.flac"
giSmpPitch[592] = 80.056
giSmpLoopStart[592] = 1.23900
giSmpLoopEnd[592] = 2.16000
giSmpXfade[592] = 0.100
giSmpAttack[592] = 0.541
giSmpGain[592] = 1.000
gSSmpFile[593] = "Iowa_strings/viola/viola_mf_081_A.flac"
giSmpPitch[593] = 80.964
giSmpLoopStart[593] = 0.80134
giSmpLoopEnd[593] = 1.80000
giSmpXfade[593] = 0.150
giSmpAttack[593] = 0.553
giSmpGain[593] = 1.000
gSSmpFile[594] = "Iowa_strings/viola/viola_mf_082_A.flac"
giSmpPitch[594] = 82.016
giSmpLoopStart[594] = 1.65875
giSmpLoopEnd[594] = 2.40000
giSmpXfade[594] = 0.060
giSmpAttack[594] = 0.591
giSmpGain[594] = 1.000
gSSmpFile[595] = "Iowa_strings/viola/viola_mf_083_A.flac"
giSmpPitch[595] = 83.044
giSmpLoopStart[595] = 1.34054
giSmpLoopEnd[595] = 2.04000
giSmpXfade[595] = 0.040
giSmpAttack[595] = 0.682
giSmpGain[595] = 1.000
gSSmpFile[596] = "Iowa_strings/viola/viola_mf_084_A.flac"
giSmpPitch[596] = 83.939
giSmpLoopStart[596] = 0.94132
giSmpLoopEnd[596] = 1.86000
giSmpXfade[596] = 0.250
giSmpAttack[596] = 0.421
giSmpGain[596] = 1.000
gSSmpFile[597] = "Iowa_strings/viola/viola_mf_085_A.flac"
giSmpPitch[597] = 84.820
giSmpLoopStart[597] = 1.38034
giSmpLoopEnd[597] = 2.24000
giSmpXfade[597] = 0.350
giSmpAttack[597] = 0.609
giSmpGain[597] = 1.000
gSSmpFile[598] = "Iowa_strings/viola/viola_mf_086_A.flac"
giSmpPitch[598] = 85.880
giSmpLoopStart[598] = 0.90041
giSmpLoopEnd[598] = 2.00000
giSmpXfade[598] = 0.150
giSmpAttack[598] = 0.559
giSmpGain[598] = 1.000
gSSmpFile[599] = "Iowa_strings/viola/viola_mf_087_A.flac"
giSmpPitch[599] = 86.773
giSmpLoopStart[599] = 0.78018
giSmpLoopEnd[599] = 1.76000
giSmpXfade[599] = 0.040
giSmpAttack[599] = 0.509
giSmpGain[599] = 1.000
gSSmpFile[600] = "Iowa_strings/viola/viola_mf_088_A.flac"
giSmpPitch[600] = 87.737
giSmpLoopStart[600] = 1.01959
giSmpLoopEnd[600] = 1.86000
giSmpXfade[600] = 0.040
giSmpAttack[600] = 0.495
giSmpGain[600] = 1.000
gSSmpFile[601] = "Iowa_strings/viola/viola_mf_089_A.flac"
giSmpPitch[601] = 88.703
giSmpLoopStart[601] = 0.65957
giSmpLoopEnd[601] = 1.90000
giSmpXfade[601] = 0.040
giSmpAttack[601] = 0.355
giSmpGain[601] = 1.000
gSSmpFile[602] = "Iowa_strings/viola/viola_mf_090_A.flac"
giSmpPitch[602] = 89.772
giSmpLoopStart[602] = 0.76079
giSmpLoopEnd[602] = 1.30000
giSmpXfade[602] = 0.040
giSmpAttack[602] = 0.557
giSmpGain[602] = 1.000
gSSmpFile[603] = "Iowa_strings/viola/viola_mf_091_A.flac"
giSmpPitch[603] = 90.793
giSmpLoopStart[603] = 0.62018
giSmpLoopEnd[603] = 1.14000
giSmpXfade[603] = 0.100
giSmpAttack[603] = 0.503
giSmpGain[603] = 1.000
gSSmpFile[604] = "Iowa_strings/viola/viola_mf_092_A.flac"
giSmpPitch[604] = 91.780
giSmpLoopStart[604] = 1.00955
giSmpLoopEnd[604] = 1.45669
giSmpXfade[604] = 0.040
giSmpAttack[604] = 0.740
giSmpGain[604] = 1.000
gSSmpFile[605] = "Iowa_strings/viola/viola_mf_093_A.flac"
giSmpPitch[605] = 92.999
giSmpLoopStart[605] = 1.32068
giSmpLoopEnd[605] = 1.74000
giSmpXfade[605] = 0.040
giSmpAttack[605] = 0.688
giSmpGain[605] = 1.000
gSSmpFile[688] = "Iowa_strings/viola/viola_ff_048_C.flac"
giSmpPitch[688] = 48.011
giSmpLoopStart[688] = 0.68449
giSmpLoopEnd[688] = 2.02000
giSmpXfade[688] = 0.350
giSmpAttack[688] = 0.399
giSmpGain[688] = 1.000
gSSmpFile[689] = "Iowa_strings/viola/viola_ff_049_C.flac"
giSmpPitch[689] = 49.003
giSmpLoopStart[689] = 0.39571
giSmpLoopEnd[689] = 1.46000
giSmpXfade[689] = 0.350
giSmpAttack[689] = 0.166
giSmpGain[689] = 1.000
gSSmpFile[690] = "Iowa_strings/viola/viola_ff_050_C.flac"
giSmpPitch[690] = 49.832
giSmpLoopStart[690] = 0.75422
giSmpLoopEnd[690] = 1.52000
giSmpXfade[690] = 0.250
giSmpAttack[690] = 0.331
giSmpGain[690] = 1.000
gSSmpFile[691] = "Iowa_strings/viola/viola_ff_051_C.flac"
giSmpPitch[691] = 50.892
giSmpLoopStart[691] = 0.56406
giSmpLoopEnd[691] = 1.44000
giSmpXfade[691] = 0.060
giSmpAttack[691] = 0.333
giSmpGain[691] = 1.000
gSSmpFile[692] = "Iowa_strings/viola/viola_ff_052_C.flac"
giSmpPitch[692] = 51.834
giSmpLoopStart[692] = 0.44678
giSmpLoopEnd[692] = 1.58000
giSmpXfade[692] = 0.060
giSmpAttack[692] = 0.297
giSmpGain[692] = 1.000
gSSmpFile[693] = "Iowa_strings/viola/viola_ff_053_C.flac"
giSmpPitch[693] = 52.855
giSmpLoopStart[693] = 0.46079
giSmpLoopEnd[693] = 2.12000
giSmpXfade[693] = 0.060
giSmpAttack[693] = 0.313
giSmpGain[693] = 1.000
gSSmpFile[694] = "Iowa_strings/viola/viola_ff_054_C.flac"
giSmpPitch[694] = 53.880
giSmpLoopStart[694] = 0.37639
giSmpLoopEnd[694] = 2.06000
giSmpXfade[694] = 0.350
giSmpAttack[694] = 0.220
giSmpGain[694] = 1.000
gSSmpFile[695] = "Iowa_strings/viola/viola_ff_055_G.flac"
giSmpPitch[695] = 55.018
giSmpLoopStart[695] = 1.29744
giSmpLoopEnd[695] = 1.96000
giSmpXfade[695] = 0.250
giSmpAttack[695] = 0.076
giSmpGain[695] = 0.349
gSSmpFile[696] = "Iowa_strings/viola/viola_ff_056_G.flac"
giSmpPitch[696] = 55.996
giSmpLoopStart[696] = 0.47429
giSmpLoopEnd[696] = 1.46000
giSmpXfade[696] = 0.350
giSmpAttack[696] = 0.301
giSmpGain[696] = 1.000
gSSmpFile[697] = "Iowa_strings/viola/viola_ff_057_G.flac"
giSmpPitch[697] = 57.024
giSmpLoopStart[697] = 0.48410
giSmpLoopEnd[697] = 1.66000
giSmpXfade[697] = 0.350
giSmpAttack[697] = 0.339
giSmpGain[697] = 1.000
gSSmpFile[698] = "Iowa_strings/viola/viola_ff_058_G.flac"
giSmpPitch[698] = 57.967
giSmpLoopStart[698] = 0.62367
giSmpLoopEnd[698] = 2.12000
giSmpXfade[698] = 0.250
giSmpAttack[698] = 0.405
giSmpGain[698] = 1.000
gSSmpFile[699] = "Iowa_strings/viola/viola_ff_059_G.flac"
giSmpPitch[699] = 58.951
giSmpLoopStart[699] = 0.68220
giSmpLoopEnd[699] = 1.98000
giSmpXfade[699] = 0.250
giSmpAttack[699] = 0.437
giSmpGain[699] = 1.000
gSSmpFile[700] = "Iowa_strings/viola/viola_ff_060_G.flac"
giSmpPitch[700] = 60.079
giSmpLoopStart[700] = 1.09617
giSmpLoopEnd[700] = 2.16000
giSmpXfade[700] = 0.250
giSmpAttack[700] = 0.220
giSmpGain[700] = 1.000
gSSmpFile[701] = "Iowa_strings/viola/viola_ff_061_G.flac"
giSmpPitch[701] = 61.195
giSmpLoopStart[701] = 0.65968
giSmpLoopEnd[701] = 1.78000
giSmpXfade[701] = 0.150
giSmpAttack[701] = 0.415
giSmpGain[701] = 1.000
gSSmpFile[702] = "Iowa_strings/viola/viola_ff_062_D.flac"
giSmpPitch[702] = 62.015
giSmpLoopStart[702] = 1.21603
giSmpLoopEnd[702] = 2.26000
giSmpXfade[702] = 0.350
giSmpAttack[702] = 0.417
giSmpGain[702] = 1.000
gSSmpFile[703] = "Iowa_strings/viola/viola_ff_063_D.flac"
giSmpPitch[703] = 62.919
giSmpLoopStart[703] = 0.64177
giSmpLoopEnd[703] = 2.18000
giSmpXfade[703] = 0.150
giSmpAttack[703] = 0.343
giSmpGain[703] = 1.000
gSSmpFile[704] = "Iowa_strings/viola/viola_ff_064_D.flac"
giSmpPitch[704] = 63.934
giSmpLoopStart[704] = 0.56358
giSmpLoopEnd[704] = 1.94000
giSmpXfade[704] = 0.350
giSmpAttack[704] = 0.407
giSmpGain[704] = 1.000
gSSmpFile[705] = "Iowa_strings/viola/viola_ff_065_D.flac"
giSmpPitch[705] = 64.984
giSmpLoopStart[705] = 0.68193
giSmpLoopEnd[705] = 2.16000
giSmpXfade[705] = 0.100
giSmpAttack[705] = 0.341
giSmpGain[705] = 1.000
gSSmpFile[706] = "Iowa_strings/viola/viola_ff_066_D.flac"
giSmpPitch[706] = 66.086
giSmpLoopStart[706] = 1.18367
giSmpLoopEnd[706] = 2.22000
giSmpXfade[706] = 0.060
giSmpAttack[706] = 0.431
giSmpGain[706] = 1.000
gSSmpFile[707] = "Iowa_strings/viola/viola_ff_067_G.flac"
giSmpPitch[707] = 67.073
giSmpLoopStart[707] = 0.74249
giSmpLoopEnd[707] = 1.32000
giSmpXfade[707] = 0.250
giSmpAttack[707] = 0.485
giSmpGain[707] = 1.000
gSSmpFile[708] = "Iowa_strings/viola/viola_ff_068_D.flac"
giSmpPitch[708] = 68.172
giSmpLoopStart[708] = 1.17878
giSmpLoopEnd[708] = 2.32000
giSmpXfade[708] = 0.350
giSmpAttack[708] = 0.489
giSmpGain[708] = 1.000
gSSmpFile[709] = "Iowa_strings/viola/viola_ff_069_A.flac"
giSmpPitch[709] = 69.072
giSmpLoopStart[709] = 1.15710
giSmpLoopEnd[709] = 1.66000
giSmpXfade[709] = 0.150
giSmpAttack[709] = 0.443
giSmpGain[709] = 1.000
gSSmpFile[710] = "Iowa_strings/viola/viola_ff_070_D.flac"
giSmpPitch[710] = 70.136
giSmpLoopStart[710] = 0.92224
giSmpLoopEnd[710] = 2.40000
giSmpXfade[710] = 0.150
giSmpAttack[710] = 0.499
giSmpGain[710] = 1.000
gSSmpFile[711] = "Iowa_strings/viola/viola_ff_071_A.flac"
giSmpPitch[711] = 70.877
giSmpLoopStart[711] = 0.96122
giSmpLoopEnd[711] = 1.48000
giSmpXfade[711] = 0.150
giSmpAttack[711] = 0.301
giSmpGain[711] = 1.000
gSSmpFile[712] = "Iowa_strings/viola/viola_ff_072_A.flac"
giSmpPitch[712] = 71.975
giSmpLoopStart[712] = 0.61991
giSmpLoopEnd[712] = 1.46000
giSmpXfade[712] = 0.040
giSmpAttack[712] = 0.229
giSmpGain[712] = 1.000
gSSmpFile[713] = "Iowa_strings/viola/viola_ff_073_A.flac"
giSmpPitch[713] = 72.889
giSmpLoopStart[713] = 0.98193
giSmpLoopEnd[713] = 1.74000
giSmpXfade[713] = 0.250
giSmpAttack[713] = 0.335
giSmpGain[713] = 1.000
gSSmpFile[714] = "Iowa_strings/viola/viola_ff_074_A.flac"
giSmpPitch[714] = 73.994
giSmpLoopStart[714] = 0.56181
giSmpLoopEnd[714] = 1.70000
giSmpXfade[714] = 0.060
giSmpAttack[714] = 0.463
giSmpGain[714] = 1.000
gSSmpFile[715] = "Iowa_strings/viola/viola_ff_075_A.flac"
giSmpPitch[715] = 74.767
giSmpLoopStart[715] = 0.31918
giSmpLoopEnd[715] = 1.52000
giSmpXfade[715] = 0.150
giSmpAttack[715] = 0.206
giSmpGain[715] = 1.000
gSSmpFile[716] = "Iowa_strings/viola/viola_ff_076_A.flac"
giSmpPitch[716] = 75.839
giSmpLoopStart[716] = 0.41785
giSmpLoopEnd[716] = 1.70000
giSmpXfade[716] = 0.040
giSmpAttack[716] = 0.247
giSmpGain[716] = 1.000
gSSmpFile[717] = "Iowa_strings/viola/viola_ff_077_A.flac"
giSmpPitch[717] = 76.879
giSmpLoopStart[717] = 0.67805
giSmpLoopEnd[717] = 1.56000
giSmpXfade[717] = 0.350
giSmpAttack[717] = 0.305
giSmpGain[717] = 1.000
gSSmpFile[718] = "Iowa_strings/viola/viola_ff_078_A.flac"
giSmpPitch[718] = 77.821
giSmpLoopStart[718] = 0.52147
giSmpLoopEnd[718] = 1.52000
giSmpXfade[718] = 0.040
giSmpAttack[718] = 0.301
giSmpGain[718] = 1.000
gSSmpFile[719] = "Iowa_strings/viola/viola_ff_079_A.flac"
giSmpPitch[719] = 79.019
giSmpLoopStart[719] = 1.08175
giSmpLoopEnd[719] = 1.64000
giSmpXfade[719] = 0.040
giSmpAttack[719] = 0.431
giSmpGain[719] = 1.000
gSSmpFile[720] = "Iowa_strings/viola/viola_ff_080_A.flac"
giSmpPitch[720] = 80.045
giSmpLoopStart[720] = 1.35884
giSmpLoopEnd[720] = 1.92000
giSmpXfade[720] = 0.250
giSmpAttack[720] = 0.497
giSmpGain[720] = 1.000
gSSmpFile[721] = "Iowa_strings/viola/viola_ff_081_A.flac"
giSmpPitch[721] = 80.869
giSmpLoopStart[721] = 0.86000
giSmpLoopEnd[721] = 1.44000
giSmpXfade[721] = 0.250
giSmpAttack[721] = 0.373
giSmpGain[721] = 1.000
gSSmpFile[722] = "Iowa_strings/viola/viola_ff_082_A.flac"
giSmpPitch[722] = 82.116
giSmpLoopStart[722] = 0.55866
giSmpLoopEnd[722] = 1.02000
giSmpXfade[722] = 0.150
giSmpAttack[722] = 0.411
giSmpGain[722] = 1.000
gSSmpFile[723] = "Iowa_strings/viola/viola_ff_083_A.flac"
giSmpPitch[723] = 82.997
giSmpLoopStart[723] = 1.19914
giSmpLoopEnd[723] = 1.68000
giSmpXfade[723] = 0.060
giSmpAttack[723] = 0.245
giSmpGain[723] = 1.000
gSSmpFile[724] = "Iowa_strings/viola/viola_ff_084_A.flac"
giSmpPitch[724] = 84.054
giSmpLoopStart[724] = 1.14039
giSmpLoopEnd[724] = 1.62000
giSmpXfade[724] = 0.150
giSmpAttack[724] = 0.172
giSmpGain[724] = 1.000
gSSmpFile[725] = "Iowa_strings/viola/viola_ff_085_A.flac"
giSmpPitch[725] = 85.003
giSmpLoopStart[725] = 0.44120
giSmpLoopEnd[725] = 1.22000
giSmpXfade[725] = 0.060
giSmpAttack[725] = 0.267
giSmpGain[725] = 1.000
gSSmpFile[726] = "Iowa_strings/viola/viola_ff_086_A.flac"
giSmpPitch[726] = 85.994
giSmpLoopStart[726] = 1.23941
giSmpLoopEnd[726] = 1.86000
giSmpXfade[726] = 0.150
giSmpAttack[726] = 0.371
giSmpGain[726] = 1.000
gSSmpFile[727] = "Iowa_strings/viola/viola_ff_087_A.flac"
giSmpPitch[727] = 86.867
giSmpLoopStart[727] = 0.65900
giSmpLoopEnd[727] = 1.30000
giSmpXfade[727] = 0.040
giSmpAttack[727] = 0.245
giSmpGain[727] = 1.000
gSSmpFile[728] = "Iowa_strings/viola/viola_ff_088_A.flac"
giSmpPitch[728] = 88.021
giSmpLoopStart[728] = 0.57950
giSmpLoopEnd[728] = 1.32000
giSmpXfade[728] = 0.150
giSmpAttack[728] = 0.433
giSmpGain[728] = 1.000
gSSmpFile[729] = "Iowa_strings/viola/viola_ff_089_A.flac"
giSmpPitch[729] = 88.892
giSmpLoopStart[729] = 0.95916
giSmpLoopEnd[729] = 1.54000
giSmpXfade[729] = 0.150
giSmpAttack[729] = 0.247
giSmpGain[729] = 1.000
gSSmpFile[730] = "Iowa_strings/viola/viola_ff_090_A.flac"
giSmpPitch[730] = 90.106
giSmpLoopStart[730] = 0.52007
giSmpLoopEnd[730] = 0.98000
giSmpXfade[730] = 0.040
giSmpAttack[730] = 0.367
giSmpGain[730] = 1.000
gSSmpFile[731] = "Iowa_strings/viola/viola_ff_091_A.flac"
giSmpPitch[731] = 90.953
giSmpLoopStart[731] = 0.56045
giSmpLoopEnd[731] = 1.44000
giSmpXfade[731] = 0.250
giSmpAttack[731] = 0.477
giSmpGain[731] = 1.000
gSSmpFile[732] = "Iowa_strings/viola/viola_ff_092_A.flac"
giSmpPitch[732] = 92.116
giSmpLoopStart[732] = 0.41932
giSmpLoopEnd[732] = 1.06000
giSmpXfade[732] = 0.040
giSmpAttack[732] = 0.315
giSmpGain[732] = 1.000
gSSmpFile[733] = "Iowa_strings/viola/viola_ff_093_A.flac"
giSmpPitch[733] = 92.977
giSmpLoopStart[733] = 1.14063
giSmpLoopEnd[733] = 1.62000
giSmpXfade[733] = 0.060
giSmpAttack[733] = 0.327
giSmpGain[733] = 1.000
gSSmpFile[804] = "Iowa_strings/cello/cello_pp_036_C.flac"
giSmpPitch[804] = 36.009
giSmpLoopStart[804] = 0.97753
giSmpLoopEnd[804] = 2.52000
giSmpXfade[804] = 0.350
giSmpAttack[804] = 0.317
giSmpGain[804] = 1.000
gSSmpFile[805] = "Iowa_strings/cello/cello_pp_037_C.flac"
giSmpPitch[805] = 37.044
giSmpLoopStart[805] = 0.93488
giSmpLoopEnd[805] = 2.90000
giSmpXfade[805] = 0.350
giSmpAttack[805] = 0.136
giSmpGain[805] = 1.000
gSSmpFile[806] = "Iowa_strings/cello/cello_pp_038_C.flac"
giSmpPitch[806] = 38.119
giSmpLoopStart[806] = 0.51540
giSmpLoopEnd[806] = 1.42000
giSmpXfade[806] = 0.350
giSmpAttack[806] = 0.142
giSmpGain[806] = 1.000
gSSmpFile[807] = "Iowa_strings/cello/cello_pp_039_C.flac"
giSmpPitch[807] = 39.207
giSmpLoopStart[807] = 1.63426
giSmpLoopEnd[807] = 2.52000
giSmpXfade[807] = 0.350
giSmpAttack[807] = 0.363
giSmpGain[807] = 1.000
gSSmpFile[808] = "Iowa_strings/cello/cello_pp_040_C.flac"
giSmpPitch[808] = 40.007
giSmpLoopStart[808] = 1.02878
giSmpLoopEnd[808] = 2.62000
giSmpXfade[808] = 0.350
giSmpAttack[808] = 0.070
giSmpGain[808] = 1.000
gSSmpFile[809] = "Iowa_strings/cello/cello_pp_041_C.flac"
giSmpPitch[809] = 41.397
giSmpLoopStart[809] = 1.09263
giSmpLoopEnd[809] = 2.62000
giSmpXfade[809] = 0.350
giSmpAttack[809] = 0.104
giSmpGain[809] = 1.000
gSSmpFile[810] = "Iowa_strings/cello/cello_pp_042_C.flac"
giSmpPitch[810] = 42.212
giSmpLoopStart[810] = 0.77875
giSmpLoopEnd[810] = 2.24000
giSmpXfade[810] = 0.350
giSmpAttack[810] = 0.074
giSmpGain[810] = 1.000
gSSmpFile[811] = "Iowa_strings/cello/cello_pp_043_G.flac"
giSmpPitch[811] = 43.019
giSmpLoopStart[811] = 0.83224
giSmpLoopEnd[811] = 2.12000
giSmpXfade[811] = 0.350
giSmpAttack[811] = 0.239
giSmpGain[811] = 1.000
gSSmpFile[812] = "Iowa_strings/cello/cello_pp_044_G.flac"
giSmpPitch[812] = 44.140
giSmpLoopStart[812] = 1.06673
giSmpLoopEnd[812] = 1.68000
giSmpXfade[812] = 0.250
giSmpAttack[812] = 0.301
giSmpGain[812] = 1.000
gSSmpFile[813] = "Iowa_strings/cello/cello_pp_045_G.flac"
giSmpPitch[813] = 45.276
giSmpLoopStart[813] = 1.42927
giSmpLoopEnd[813] = 2.10000
giSmpXfade[813] = 0.250
giSmpAttack[813] = 0.154
giSmpGain[813] = 1.000
gSSmpFile[814] = "Iowa_strings/cello/cello_pp_046_G.flac"
giSmpPitch[814] = 46.253
giSmpLoopStart[814] = 1.69138
giSmpLoopEnd[814] = 2.92000
giSmpXfade[814] = 0.350
giSmpAttack[814] = 0.052
giSmpGain[814] = 1.000
gSSmpFile[815] = "Iowa_strings/cello/cello_pp_047_G.flac"
giSmpPitch[815] = 47.233
giSmpLoopStart[815] = 0.57091
giSmpLoopEnd[815] = 1.80000
giSmpXfade[815] = 0.350
giSmpAttack[815] = 0.267
giSmpGain[815] = 1.000
gSSmpFile[816] = "Iowa_strings/cello/cello_pp_048_G.flac"
giSmpPitch[816] = 48.408
giSmpLoopStart[816] = 1.02909
giSmpLoopEnd[816] = 2.44000
giSmpXfade[816] = 0.350
giSmpAttack[816] = 0.090
giSmpGain[816] = 1.000
gSSmpFile[817] = "Iowa_strings/cello/cello_pp_049_G.flac"
giSmpPitch[817] = 49.118
giSmpLoopStart[817] = 1.10628
giSmpLoopEnd[817] = 2.46000
giSmpXfade[817] = 0.350
giSmpAttack[817] = 0.237
giSmpGain[817] = 1.000
gSSmpFile[818] = "Iowa_strings/cello/cello_pp_050_D.flac"
giSmpPitch[818] = 50.036
giSmpLoopStart[818] = 0.74558
giSmpLoopEnd[818] = 1.68000
giSmpXfade[818] = 0.350
giSmpAttack[818] = 0.078
giSmpGain[818] = 1.000
gSSmpFile[819] = "Iowa_strings/cello/cello_pp_051_G.flac"
giSmpPitch[819] = 51.267
giSmpLoopStart[819] = 1.10653
giSmpLoopEnd[819] = 1.66000
giSmpXfade[819] = 0.060
giSmpAttack[819] = 0.152
giSmpGain[819] = 1.000
gSSmpFile[820] = "Iowa_strings/cello/cello_pp_052_D.flac"
giSmpPitch[820] = 52.215
giSmpLoopStart[820] = 0.75907
giSmpLoopEnd[820] = 2.02000
giSmpXfade[820] = 0.350
giSmpAttack[820] = 0.148
giSmpGain[820] = 1.000
gSSmpFile[821] = "Iowa_strings/cello/cello_pp_053_D.flac"
giSmpPitch[821] = 52.971
giSmpLoopStart[821] = 1.51796
giSmpLoopEnd[821] = 2.90000
giSmpXfade[821] = 0.350
giSmpAttack[821] = 0.383
giSmpGain[821] = 1.000
gSSmpFile[822] = "Iowa_strings/cello/cello_pp_054_D.flac"
giSmpPitch[822] = 54.201
giSmpLoopStart[822] = 0.84791
giSmpLoopEnd[822] = 1.62000
giSmpXfade[822] = 0.350
giSmpAttack[822] = 0.088
giSmpGain[822] = 1.000
gSSmpFile[823] = "Iowa_strings/cello/cello_pp_055_D.flac"
giSmpPitch[823] = 55.258
giSmpLoopStart[823] = 0.98311
giSmpLoopEnd[823] = 1.56000
giSmpXfade[823] = 0.250
giSmpAttack[823] = 0.100
giSmpGain[823] = 1.000
gSSmpFile[824] = "Iowa_strings/cello/cello_pp_056_D.flac"
giSmpPitch[824] = 56.247
giSmpLoopStart[824] = 0.74426
giSmpLoopEnd[824] = 1.74000
giSmpXfade[824] = 0.350
giSmpAttack[824] = 0.198
giSmpGain[824] = 1.000
gSSmpFile[825] = "Iowa_strings/cello/cello_pp_057_A.flac"
giSmpPitch[825] = 57.047
giSmpLoopStart[825] = 0.76662
giSmpLoopEnd[825] = 1.42000
giSmpXfade[825] = 0.250
giSmpAttack[825] = 0.000
giSmpGain[825] = 0.613
gSSmpFile[826] = "Iowa_strings/cello/cello_pp_058_A.flac"
giSmpPitch[826] = 57.990
giSmpLoopStart[826] = 0.72497
giSmpLoopEnd[826] = 1.56000
giSmpXfade[826] = 0.350
giSmpAttack[826] = 0.162
giSmpGain[826] = 1.000
gSSmpFile[827] = "Iowa_strings/cello/cello_pp_059_D.flac"
giSmpPitch[827] = 59.376
giSmpLoopStart[827] = 0.65764
giSmpLoopEnd[827] = 2.44000
giSmpXfade[827] = 0.100
giSmpAttack[827] = 0.253
giSmpGain[827] = 1.000
gSSmpFile[828] = "Iowa_strings/cello/cello_pp_060_A.flac"
giSmpPitch[828] = 60.149
giSmpLoopStart[828] = 0.62410
giSmpLoopEnd[828] = 1.52000
giSmpXfade[828] = 0.350
giSmpAttack[828] = 0.186
giSmpGain[828] = 1.000
gSSmpFile[829] = "Iowa_strings/cello/cello_pp_061_A.flac"
giSmpPitch[829] = 61.150
giSmpLoopStart[829] = 0.75787
giSmpLoopEnd[829] = 1.58000
giSmpXfade[829] = 0.350
giSmpAttack[829] = 0.162
giSmpGain[829] = 1.000
gSSmpFile[830] = "Iowa_strings/cello/cello_pp_062_D.flac"
giSmpPitch[830] = 62.185
giSmpLoopStart[830] = 1.01723
giSmpLoopEnd[830] = 1.92000
giSmpXfade[830] = 0.350
giSmpAttack[830] = 0.196
giSmpGain[830] = 1.000
gSSmpFile[831] = "Iowa_strings/cello/cello_pp_063_A.flac"
giSmpPitch[831] = 63.152
giSmpLoopStart[831] = 1.06240
giSmpLoopEnd[831] = 1.90000
giSmpXfade[831] = 0.350
giSmpAttack[831] = 0.235
giSmpGain[831] = 1.000
gSSmpFile[832] = "Iowa_strings/cello/cello_pp_064_D.flac"
giSmpPitch[832] = 64.334
giSmpLoopStart[832] = 0.78351
giSmpLoopEnd[832] = 1.48000
giSmpXfade[832] = 0.250
giSmpAttack[832] = 0.253
giSmpGain[832] = 1.000
gSSmpFile[833] = "Iowa_strings/cello/cello_pp_065_A.flac"
giSmpPitch[833] = 65.194
giSmpLoopStart[833] = 0.91712
giSmpLoopEnd[833] = 1.92000
giSmpXfade[833] = 0.250
giSmpAttack[833] = 0.365
giSmpGain[833] = 1.000
gSSmpFile[834] = "Iowa_strings/cello/cello_pp_066_A.flac"
giSmpPitch[834] = 66.219
giSmpLoopStart[834] = 1.20277
giSmpLoopEnd[834] = 2.06000
giSmpXfade[834] = 0.350
giSmpAttack[834] = 0.122
giSmpGain[834] = 0.422
gSSmpFile[835] = "Iowa_strings/cello/cello_pp_066_A.flac"
giSmpPitch[835] = 66.219
giSmpLoopStart[835] = 1.20277
giSmpLoopEnd[835] = 2.06000
giSmpXfade[835] = 0.350
giSmpAttack[835] = 0.122
giSmpGain[835] = 0.422
gSSmpFile[836] = "Iowa_strings/cello/cello_pp_068_A.flac"
giSmpPitch[836] = 68.020
giSmpLoopStart[836] = 0.86240
giSmpLoopEnd[836] = 1.72000
giSmpXfade[836] = 0.350
giSmpAttack[836] = 0.227
giSmpGain[836] = 1.000
gSSmpFile[837] = "Iowa_strings/cello/cello_pp_069_A.flac"
giSmpPitch[837] = 69.191
giSmpLoopStart[837] = 0.88159
giSmpLoopEnd[837] = 2.06000
giSmpXfade[837] = 0.350
giSmpAttack[837] = 0.026
giSmpGain[837] = 0.431
gSSmpFile[838] = "Iowa_strings/cello/cello_pp_070_A.flac"
giSmpPitch[838] = 70.331
giSmpLoopStart[838] = 0.66100
giSmpLoopEnd[838] = 1.66000
giSmpXfade[838] = 0.100
giSmpAttack[838] = 0.182
giSmpGain[838] = 1.000
gSSmpFile[839] = "Iowa_strings/cello/cello_pp_071_A.flac"
giSmpPitch[839] = 71.219
giSmpLoopStart[839] = 0.80027
giSmpLoopEnd[839] = 1.78000
giSmpXfade[839] = 0.350
giSmpAttack[839] = 0.251
giSmpGain[839] = 1.000
gSSmpFile[840] = "Iowa_strings/cello/cello_pp_072_A.flac"
giSmpPitch[840] = 72.214
giSmpLoopStart[840] = 1.19780
giSmpLoopEnd[840] = 2.42000
giSmpXfade[840] = 0.350
giSmpAttack[840] = 0.196
giSmpGain[840] = 1.000
gSSmpFile[841] = "Iowa_strings/cello/cello_pp_073_D.flac"
giSmpPitch[841] = 73.246
giSmpLoopStart[841] = 0.84256
giSmpLoopEnd[841] = 1.76000
giSmpXfade[841] = 0.350
giSmpAttack[841] = 0.142
giSmpGain[841] = 1.000
gSSmpFile[842] = "Iowa_strings/cello/cello_pp_074_D.flac"
giSmpPitch[842] = 74.483
giSmpLoopStart[842] = 1.23844
giSmpLoopEnd[842] = 2.24000
giSmpXfade[842] = 0.060
giSmpAttack[842] = 0.549
giSmpGain[842] = 1.000
gSSmpFile[843] = "Iowa_strings/cello/cello_pp_074_D.flac"
giSmpPitch[843] = 74.483
giSmpLoopStart[843] = 1.23844
giSmpLoopEnd[843] = 2.24000
giSmpXfade[843] = 0.060
giSmpAttack[843] = 0.549
giSmpGain[843] = 1.000
gSSmpFile[844] = "Iowa_strings/cello/cello_pp_077_A.flac"
giSmpPitch[844] = 76.763
giSmpLoopStart[844] = 0.98156
giSmpLoopEnd[844] = 2.14000
giSmpXfade[844] = 0.350
giSmpAttack[844] = 0.002
giSmpGain[844] = 0.426
gSSmpFile[845] = "Iowa_strings/cello/cello_pp_077_A.flac"
giSmpPitch[845] = 76.763
giSmpLoopStart[845] = 0.98156
giSmpLoopEnd[845] = 2.14000
giSmpXfade[845] = 0.350
giSmpAttack[845] = 0.002
giSmpGain[845] = 0.426
gSSmpFile[846] = "Iowa_strings/cello/cello_pp_078_A.flac"
giSmpPitch[846] = 78.027
giSmpLoopStart[846] = 0.93964
giSmpLoopEnd[846] = 1.74000
giSmpXfade[846] = 0.250
giSmpAttack[846] = 0.024
giSmpGain[846] = 0.402
gSSmpFile[847] = "Iowa_strings/cello/cello_pp_078_A.flac"
giSmpPitch[847] = 78.027
giSmpLoopStart[847] = 0.93964
giSmpLoopEnd[847] = 1.74000
giSmpXfade[847] = 0.250
giSmpAttack[847] = 0.024
giSmpGain[847] = 0.402
gSSmpFile[848] = "Iowa_strings/cello/cello_pp_081_A.flac"
giSmpPitch[848] = 80.987
giSmpLoopStart[848] = 0.98079
giSmpLoopEnd[848] = 1.86000
giSmpXfade[848] = 0.250
giSmpAttack[848] = 0.000
giSmpGain[848] = 0.365
gSSmpFile[849] = "Iowa_strings/cello/cello_pp_081_A.flac"
giSmpPitch[849] = 80.987
giSmpLoopStart[849] = 0.98079
giSmpLoopEnd[849] = 1.86000
giSmpXfade[849] = 0.250
giSmpAttack[849] = 0.000
giSmpGain[849] = 0.365
gSSmpFile[932] = "Iowa_strings/cello/cello_mf_036_C.flac"
giSmpPitch[932] = 36.061
giSmpLoopStart[932] = 1.57871
giSmpLoopEnd[932] = 2.60000
giSmpXfade[932] = 0.350
giSmpAttack[932] = 0.116
giSmpGain[932] = 0.409
gSSmpFile[933] = "Iowa_strings/cello/cello_mf_037_C.flac"
giSmpPitch[933] = 36.983
giSmpLoopStart[933] = 0.42878
giSmpLoopEnd[933] = 1.66000
giSmpXfade[933] = 0.350
giSmpAttack[933] = 0.136
giSmpGain[933] = 1.000
gSSmpFile[934] = "Iowa_strings/cello/cello_mf_038_C.flac"
giSmpPitch[934] = 38.023
giSmpLoopStart[934] = 0.61531
giSmpLoopEnd[934] = 2.38000
giSmpXfade[934] = 0.350
giSmpAttack[934] = 0.058
giSmpGain[934] = 1.000
gSSmpFile[935] = "Iowa_strings/cello/cello_mf_039_C.flac"
giSmpPitch[935] = 38.973
giSmpLoopStart[935] = 0.47594
giSmpLoopEnd[935] = 1.74000
giSmpXfade[935] = 0.350
giSmpAttack[935] = 0.315
giSmpGain[935] = 1.000
gSSmpFile[936] = "Iowa_strings/cello/cello_mf_040_C.flac"
giSmpPitch[936] = 39.870
giSmpLoopStart[936] = 0.56893
giSmpLoopEnd[936] = 2.46000
giSmpXfade[936] = 0.350
giSmpAttack[936] = 0.096
giSmpGain[936] = 1.000
gSSmpFile[937] = "Iowa_strings/cello/cello_mf_041_C.flac"
giSmpPitch[937] = 40.968
giSmpLoopStart[937] = 1.01007
giSmpLoopEnd[937] = 2.92000
giSmpXfade[937] = 0.350
giSmpAttack[937] = 0.164
giSmpGain[937] = 1.000
gSSmpFile[938] = "Iowa_strings/cello/cello_mf_042_C.flac"
giSmpPitch[938] = 42.004
giSmpLoopStart[938] = 0.44927
giSmpLoopEnd[938] = 2.68000
giSmpXfade[938] = 0.350
giSmpAttack[938] = 0.080
giSmpGain[938] = 1.000
gSSmpFile[939] = "Iowa_strings/cello/cello_mf_043_G.flac"
giSmpPitch[939] = 43.055
giSmpLoopStart[939] = 0.89492
giSmpLoopEnd[939] = 2.14000
giSmpXfade[939] = 0.350
giSmpAttack[939] = 0.160
giSmpGain[939] = 1.000
gSSmpFile[940] = "Iowa_strings/cello/cello_mf_044_G.flac"
giSmpPitch[940] = 44.179
giSmpLoopStart[940] = 0.88549
giSmpLoopEnd[940] = 1.76000
giSmpXfade[940] = 0.350
giSmpAttack[940] = 0.227
giSmpGain[940] = 1.000
gSSmpFile[941] = "Iowa_strings/cello/cello_mf_045_G.flac"
giSmpPitch[941] = 45.161
giSmpLoopStart[941] = 1.47426
giSmpLoopEnd[941] = 2.50000
giSmpXfade[941] = 0.350
giSmpAttack[941] = 0.275
giSmpGain[941] = 1.000
gSSmpFile[942] = "Iowa_strings/cello/cello_mf_046_G.flac"
giSmpPitch[942] = 46.095
giSmpLoopStart[942] = 0.72526
giSmpLoopEnd[942] = 1.92000
giSmpXfade[942] = 0.350
giSmpAttack[942] = 0.074
giSmpGain[942] = 1.000
gSSmpFile[943] = "Iowa_strings/cello/cello_mf_047_G.flac"
giSmpPitch[943] = 47.042
giSmpLoopStart[943] = 0.62474
giSmpLoopEnd[943] = 1.88000
giSmpXfade[943] = 0.350
giSmpAttack[943] = 0.150
giSmpGain[943] = 1.000
gSSmpFile[944] = "Iowa_strings/cello/cello_mf_048_G.flac"
giSmpPitch[944] = 48.197
giSmpLoopStart[944] = 0.72814
giSmpLoopEnd[944] = 1.94000
giSmpXfade[944] = 0.350
giSmpAttack[944] = 0.206
giSmpGain[944] = 1.000
gSSmpFile[945] = "Iowa_strings/cello/cello_mf_049_G.flac"
giSmpPitch[945] = 49.202
giSmpLoopStart[945] = 0.93705
giSmpLoopEnd[945] = 2.20000
giSmpXfade[945] = 0.350
giSmpAttack[945] = 0.122
giSmpGain[945] = 1.000
gSSmpFile[946] = "Iowa_strings/cello/cello_mf_050_D.flac"
giSmpPitch[946] = 50.058
giSmpLoopStart[946] = 0.54574
giSmpLoopEnd[946] = 1.52000
giSmpXfade[946] = 0.350
giSmpAttack[946] = 0.064
giSmpGain[946] = 0.330
gSSmpFile[947] = "Iowa_strings/cello/cello_mf_051_D.flac"
giSmpPitch[947] = 51.046
giSmpLoopStart[947] = 0.58698
giSmpLoopEnd[947] = 2.20000
giSmpXfade[947] = 0.350
giSmpAttack[947] = 0.275
giSmpGain[947] = 1.000
gSSmpFile[948] = "Iowa_strings/cello/cello_mf_052_D.flac"
giSmpPitch[948] = 52.187
giSmpLoopStart[948] = 0.99957
giSmpLoopEnd[948] = 2.22000
giSmpXfade[948] = 0.350
giSmpAttack[948] = 0.293
giSmpGain[948] = 1.000
gSSmpFile[949] = "Iowa_strings/cello/cello_mf_053_D.flac"
giSmpPitch[949] = 53.091
giSmpLoopStart[949] = 1.42501
giSmpLoopEnd[949] = 2.32000
giSmpXfade[949] = 0.250
giSmpAttack[949] = 0.218
giSmpGain[949] = 1.000
gSSmpFile[950] = "Iowa_strings/cello/cello_mf_054_D.flac"
giSmpPitch[950] = 54.123
giSmpLoopStart[950] = 1.16773
giSmpLoopEnd[950] = 2.20000
giSmpXfade[950] = 0.350
giSmpAttack[950] = 0.461
giSmpGain[950] = 1.000
gSSmpFile[951] = "Iowa_strings/cello/cello_mf_055_D.flac"
giSmpPitch[951] = 55.155
giSmpLoopStart[951] = 1.16361
giSmpLoopEnd[951] = 2.46000
giSmpXfade[951] = 0.350
giSmpAttack[951] = 0.227
giSmpGain[951] = 1.000
gSSmpFile[952] = "Iowa_strings/cello/cello_mf_056_D.flac"
giSmpPitch[952] = 56.186
giSmpLoopStart[952] = 0.77399
giSmpLoopEnd[952] = 2.32000
giSmpXfade[952] = 0.350
giSmpAttack[952] = 0.347
giSmpGain[952] = 1.000
gSSmpFile[953] = "Iowa_strings/cello/cello_mf_057_A.flac"
giSmpPitch[953] = 57.047
giSmpLoopStart[953] = 0.69515
giSmpLoopEnd[953] = 1.58000
giSmpXfade[953] = 0.350
giSmpAttack[953] = 0.277
giSmpGain[953] = 1.000
gSSmpFile[954] = "Iowa_strings/cello/cello_mf_058_A.flac"
giSmpPitch[954] = 58.065
giSmpLoopStart[954] = 0.62345
giSmpLoopEnd[954] = 1.92000
giSmpXfade[954] = 0.100
giSmpAttack[954] = 0.247
giSmpGain[954] = 1.000
gSSmpFile[955] = "Iowa_strings/cello/cello_mf_059_A.flac"
giSmpPitch[955] = 59.124
giSmpLoopStart[955] = 0.73497
giSmpLoopEnd[955] = 1.66000
giSmpXfade[955] = 0.350
giSmpAttack[955] = 0.327
giSmpGain[955] = 1.000
gSSmpFile[956] = "Iowa_strings/cello/cello_mf_060_A.flac"
giSmpPitch[956] = 60.254
giSmpLoopStart[956] = 1.41512
giSmpLoopEnd[956] = 2.04000
giSmpXfade[956] = 0.150
giSmpAttack[956] = 0.445
giSmpGain[956] = 1.000
gSSmpFile[957] = "Iowa_strings/cello/cello_mf_060_A.flac"
giSmpPitch[957] = 60.254
giSmpLoopStart[957] = 1.41512
giSmpLoopEnd[957] = 2.04000
giSmpXfade[957] = 0.150
giSmpAttack[957] = 0.445
giSmpGain[957] = 1.000
gSSmpFile[958] = "Iowa_strings/cello/cello_mf_062_G.flac"
giSmpPitch[958] = 62.028
giSmpLoopStart[958] = 0.24279
giSmpLoopEnd[958] = 0.88000
giSmpXfade[958] = 0.250
giSmpAttack[958] = 0.062
giSmpGain[958] = 1.000
gSSmpFile[959] = "Iowa_strings/cello/cello_mf_063_A.flac"
giSmpPitch[959] = 63.033
giSmpLoopStart[959] = 0.50213
giSmpLoopEnd[959] = 2.06000
giSmpXfade[959] = 0.060
giSmpAttack[959] = 0.255
giSmpGain[959] = 1.000
gSSmpFile[960] = "Iowa_strings/cello/cello_mf_064_A.flac"
giSmpPitch[960] = 64.162
giSmpLoopStart[960] = 0.67755
giSmpLoopEnd[960] = 2.12000
giSmpXfade[960] = 0.150
giSmpAttack[960] = 0.383
giSmpGain[960] = 1.000
gSSmpFile[961] = "Iowa_strings/cello/cello_mf_065_D.flac"
giSmpPitch[961] = 64.571
giSmpLoopStart[961] = 1.16313
giSmpLoopEnd[961] = 2.38000
giSmpXfade[961] = 0.350
giSmpAttack[961] = 0.255
giSmpGain[961] = 1.000
gSSmpFile[962] = "Iowa_strings/cello/cello_mf_066_A.flac"
giSmpPitch[962] = 66.144
giSmpLoopStart[962] = 1.25909
giSmpLoopEnd[962] = 2.30000
giSmpXfade[962] = 0.100
giSmpAttack[962] = 0.279
giSmpGain[962] = 1.000
gSSmpFile[963] = "Iowa_strings/cello/cello_mf_067_A.flac"
giSmpPitch[963] = 67.159
giSmpLoopStart[963] = 1.00059
giSmpLoopEnd[963] = 1.98000
giSmpXfade[963] = 0.350
giSmpAttack[963] = 0.064
giSmpGain[963] = 0.313
gSSmpFile[964] = "Iowa_strings/cello/cello_mf_068_A.flac"
giSmpPitch[964] = 68.202
giSmpLoopStart[964] = 1.00186
giSmpLoopEnd[964] = 2.14000
giSmpXfade[964] = 0.150
giSmpAttack[964] = 0.198
giSmpGain[964] = 1.000
gSSmpFile[965] = "Iowa_strings/cello/cello_mf_069_A.flac"
giSmpPitch[965] = 69.161
giSmpLoopStart[965] = 1.02186
giSmpLoopEnd[965] = 2.82000
giSmpXfade[965] = 0.350
giSmpAttack[965] = 0.401
giSmpGain[965] = 1.000
gSSmpFile[966] = "Iowa_strings/cello/cello_mf_070_A.flac"
giSmpPitch[966] = 70.077
giSmpLoopStart[966] = 1.00313
giSmpLoopEnd[966] = 2.12000
giSmpXfade[966] = 0.350
giSmpAttack[966] = 0.327
giSmpGain[966] = 1.000
gSSmpFile[967] = "Iowa_strings/cello/cello_mf_070_A.flac"
giSmpPitch[967] = 70.077
giSmpLoopStart[967] = 1.00313
giSmpLoopEnd[967] = 2.12000
giSmpXfade[967] = 0.350
giSmpAttack[967] = 0.327
giSmpGain[967] = 1.000
gSSmpFile[968] = "Iowa_strings/cello/cello_mf_072_A.flac"
giSmpPitch[968] = 72.014
giSmpLoopStart[968] = 1.67905
giSmpLoopEnd[968] = 2.70000
giSmpXfade[968] = 0.350
giSmpAttack[968] = 0.229
giSmpGain[968] = 1.000
gSSmpFile[969] = "Iowa_strings/cello/cello_mf_073_A.flac"
giSmpPitch[969] = 73.042
giSmpLoopStart[969] = 1.03991
giSmpLoopEnd[969] = 2.72000
giSmpXfade[969] = 0.350
giSmpAttack[969] = 0.237
giSmpGain[969] = 1.000
gSSmpFile[970] = "Iowa_strings/cello/cello_mf_073_A.flac"
giSmpPitch[970] = 73.042
giSmpLoopStart[970] = 1.03991
giSmpLoopEnd[970] = 2.72000
giSmpXfade[970] = 0.350
giSmpAttack[970] = 0.237
giSmpGain[970] = 1.000
gSSmpFile[971] = "Iowa_strings/cello/cello_mf_076_A.flac"
giSmpPitch[971] = 76.206
giSmpLoopStart[971] = 0.42150
giSmpLoopEnd[971] = 1.64000
giSmpXfade[971] = 0.250
giSmpAttack[971] = 0.130
giSmpGain[971] = 1.000
gSSmpFile[972] = "Iowa_strings/cello/cello_mf_076_A.flac"
giSmpPitch[972] = 76.206
giSmpLoopStart[972] = 0.42150
giSmpLoopEnd[972] = 1.64000
giSmpXfade[972] = 0.250
giSmpAttack[972] = 0.130
giSmpGain[972] = 1.000
gSSmpFile[973] = "Iowa_strings/cello/cello_mf_076_A.flac"
giSmpPitch[973] = 76.206
giSmpLoopStart[973] = 0.42150
giSmpLoopEnd[973] = 1.64000
giSmpXfade[973] = 0.250
giSmpAttack[973] = 0.130
giSmpGain[973] = 1.000
gSSmpFile[974] = "Iowa_strings/cello/cello_mf_078_A.flac"
giSmpPitch[974] = 78.114
giSmpLoopStart[974] = 0.47930
giSmpLoopEnd[974] = 2.46000
giSmpXfade[974] = 0.100
giSmpAttack[974] = 0.132
giSmpGain[974] = 1.000
gSSmpFile[975] = "Iowa_strings/cello/cello_mf_079_A.flac"
giSmpPitch[975] = 79.020
giSmpLoopStart[975] = 1.28084
giSmpLoopEnd[975] = 2.12000
giSmpXfade[975] = 0.040
giSmpAttack[975] = 0.048
giSmpGain[975] = 1.000
gSSmpFile[976] = "Iowa_strings/cello/cello_mf_079_A.flac"
giSmpPitch[976] = 79.020
giSmpLoopStart[976] = 1.28084
giSmpLoopEnd[976] = 2.12000
giSmpXfade[976] = 0.040
giSmpAttack[976] = 0.048
giSmpGain[976] = 1.000
gSSmpFile[977] = "Iowa_strings/cello/cello_mf_081_A.flac"
giSmpPitch[977] = 81.005
giSmpLoopStart[977] = 0.60113
giSmpLoopEnd[977] = 1.18000
giSmpXfade[977] = 0.150
giSmpAttack[977] = 0.002
giSmpGain[977] = 0.336
gSSmpFile[1060] = "Iowa_strings/cello/cello_ff_036_C.flac"
giSmpPitch[1060] = 36.246
giSmpLoopStart[1060] = 0.57937
giSmpLoopEnd[1060] = 2.24000
giSmpXfade[1060] = 0.060
giSmpAttack[1060] = 0.002
giSmpGain[1060] = 0.373
gSSmpFile[1061] = "Iowa_strings/cello/cello_ff_037_C.flac"
giSmpPitch[1061] = 37.172
giSmpLoopStart[1061] = 0.64066
giSmpLoopEnd[1061] = 2.10000
giSmpXfade[1061] = 0.100
giSmpAttack[1061] = 0.002
giSmpGain[1061] = 1.000
gSSmpFile[1062] = "Iowa_strings/cello/cello_ff_038_C.flac"
giSmpPitch[1062] = 38.187
giSmpLoopStart[1062] = 0.85159
giSmpLoopEnd[1062] = 1.60000
giSmpXfade[1062] = 0.250
giSmpAttack[1062] = 0.002
giSmpGain[1062] = 0.416
gSSmpFile[1063] = "Iowa_strings/cello/cello_ff_039_C.flac"
giSmpPitch[1063] = 39.193
giSmpLoopStart[1063] = 0.24816
giSmpLoopEnd[1063] = 1.82000
giSmpXfade[1063] = 0.060
giSmpAttack[1063] = 0.038
giSmpGain[1063] = 1.000
gSSmpFile[1064] = "Iowa_strings/cello/cello_ff_040_C.flac"
giSmpPitch[1064] = 39.980
giSmpLoopStart[1064] = 0.47268
giSmpLoopEnd[1064] = 1.52000
giSmpXfade[1064] = 0.100
giSmpAttack[1064] = 0.002
giSmpGain[1064] = 1.000
gSSmpFile[1065] = "Iowa_strings/cello/cello_ff_041_C.flac"
giSmpPitch[1065] = 41.117
giSmpLoopStart[1065] = 1.35707
giSmpLoopEnd[1065] = 2.14000
giSmpXfade[1065] = 0.350
giSmpAttack[1065] = 0.022
giSmpGain[1065] = 1.000
gSSmpFile[1066] = "Iowa_strings/cello/cello_ff_042_C.flac"
giSmpPitch[1066] = 41.817
giSmpLoopStart[1066] = 0.22871
giSmpLoopEnd[1066] = 1.88000
giSmpXfade[1066] = 0.350
giSmpAttack[1066] = 0.018
giSmpGain[1066] = 1.000
gSSmpFile[1067] = "Iowa_strings/cello/cello_ff_043_G.flac"
giSmpPitch[1067] = 43.129
giSmpLoopStart[1067] = 0.70912
giSmpLoopEnd[1067] = 1.96000
giSmpXfade[1067] = 0.350
giSmpAttack[1067] = 0.008
giSmpGain[1067] = 0.307
gSSmpFile[1068] = "Iowa_strings/cello/cello_ff_044_G.flac"
giSmpPitch[1068] = 44.153
giSmpLoopStart[1068] = 0.55351
giSmpLoopEnd[1068] = 2.14000
giSmpXfade[1068] = 0.250
giSmpAttack[1068] = 0.056
giSmpGain[1068] = 1.000
gSSmpFile[1069] = "Iowa_strings/cello/cello_ff_045_G.flac"
giSmpPitch[1069] = 45.127
giSmpLoopStart[1069] = 0.33433
giSmpLoopEnd[1069] = 1.72000
giSmpXfade[1069] = 0.150
giSmpAttack[1069] = 0.008
giSmpGain[1069] = 1.000
gSSmpFile[1070] = "Iowa_strings/cello/cello_ff_046_G.flac"
giSmpPitch[1070] = 46.133
giSmpLoopStart[1070] = 0.44465
giSmpLoopEnd[1070] = 1.68000
giSmpXfade[1070] = 0.350
giSmpAttack[1070] = 0.008
giSmpGain[1070] = 1.000
gSSmpFile[1071] = "Iowa_strings/cello/cello_ff_047_G.flac"
giSmpPitch[1071] = 47.183
giSmpLoopStart[1071] = 0.22930
giSmpLoopEnd[1071] = 1.42000
giSmpXfade[1071] = 0.350
giSmpAttack[1071] = 0.020
giSmpGain[1071] = 1.000
gSSmpFile[1072] = "Iowa_strings/cello/cello_ff_048_G.flac"
giSmpPitch[1072] = 48.374
giSmpLoopStart[1072] = 0.51084
giSmpLoopEnd[1072] = 2.32000
giSmpXfade[1072] = 0.350
giSmpAttack[1072] = 0.018
giSmpGain[1072] = 1.000
gSSmpFile[1073] = "Iowa_strings/cello/cello_ff_049_G.flac"
giSmpPitch[1073] = 49.325
giSmpLoopStart[1073] = 1.62778
giSmpLoopEnd[1073] = 2.56000
giSmpXfade[1073] = 0.350
giSmpAttack[1073] = 0.006
giSmpGain[1073] = 1.000
gSSmpFile[1074] = "Iowa_strings/cello/cello_ff_050_D.flac"
giSmpPitch[1074] = 50.061
giSmpLoopStart[1074] = 0.23834
giSmpLoopEnd[1074] = 1.80000
giSmpXfade[1074] = 0.150
giSmpAttack[1074] = 0.042
giSmpGain[1074] = 1.000
gSSmpFile[1075] = "Iowa_strings/cello/cello_ff_051_D.flac"
giSmpPitch[1075] = 51.116
giSmpLoopStart[1075] = 0.86701
giSmpLoopEnd[1075] = 2.10000
giSmpXfade[1075] = 0.350
giSmpAttack[1075] = 0.016
giSmpGain[1075] = 1.000
gSSmpFile[1076] = "Iowa_strings/cello/cello_ff_052_D.flac"
giSmpPitch[1076] = 52.071
giSmpLoopStart[1076] = 0.30683
giSmpLoopEnd[1076] = 1.24000
giSmpXfade[1076] = 0.040
giSmpAttack[1076] = 0.012
giSmpGain[1076] = 1.000
gSSmpFile[1077] = "Iowa_strings/cello/cello_ff_053_D.flac"
giSmpPitch[1077] = 53.039
giSmpLoopStart[1077] = 0.46515
giSmpLoopEnd[1077] = 1.12000
giSmpXfade[1077] = 0.250
giSmpAttack[1077] = 0.024
giSmpGain[1077] = 1.000
gSSmpFile[1078] = "Iowa_strings/cello/cello_ff_054_D.flac"
giSmpPitch[1078] = 53.926
giSmpLoopStart[1078] = 0.29512
giSmpLoopEnd[1078] = 1.70000
giSmpXfade[1078] = 0.150
giSmpAttack[1078] = 0.072
giSmpGain[1078] = 1.000
gSSmpFile[1079] = "Iowa_strings/cello/cello_ff_055_D.flac"
giSmpPitch[1079] = 55.074
giSmpLoopStart[1079] = 0.43660
giSmpLoopEnd[1079] = 1.06000
giSmpXfade[1079] = 0.060
giSmpAttack[1079] = 0.014
giSmpGain[1079] = 1.000
gSSmpFile[1080] = "Iowa_strings/cello/cello_ff_056_D.flac"
giSmpPitch[1080] = 56.046
giSmpLoopStart[1080] = 0.61444
giSmpLoopEnd[1080] = 1.62000
giSmpXfade[1080] = 0.150
giSmpAttack[1080] = 0.024
giSmpGain[1080] = 1.000
gSSmpFile[1081] = "Iowa_strings/cello/cello_ff_057_A.flac"
giSmpPitch[1081] = 57.056
giSmpLoopStart[1081] = 0.90463
giSmpLoopEnd[1081] = 1.98000
giSmpXfade[1081] = 0.350
giSmpAttack[1081] = 0.002
giSmpGain[1081] = 1.000
gSSmpFile[1082] = "Iowa_strings/cello/cello_ff_058_A.flac"
giSmpPitch[1082] = 57.983
giSmpLoopStart[1082] = 0.83388
giSmpLoopEnd[1082] = 1.66000
giSmpXfade[1082] = 0.250
giSmpAttack[1082] = 0.010
giSmpGain[1082] = 1.000
gSSmpFile[1083] = "Iowa_strings/cello/cello_ff_059_A.flac"
giSmpPitch[1083] = 58.911
giSmpLoopStart[1083] = 0.87995
giSmpLoopEnd[1083] = 1.78000
giSmpXfade[1083] = 0.040
giSmpAttack[1083] = 0.000
giSmpGain[1083] = 1.000
gSSmpFile[1084] = "Iowa_strings/cello/cello_ff_060_A.flac"
giSmpPitch[1084] = 59.949
giSmpLoopStart[1084] = 0.96508
giSmpLoopEnd[1084] = 1.76000
giSmpXfade[1084] = 0.350
giSmpAttack[1084] = 0.068
giSmpGain[1084] = 1.000
gSSmpFile[1085] = "Iowa_strings/cello/cello_ff_061_A.flac"
giSmpPitch[1085] = 60.847
giSmpLoopStart[1085] = 0.24372
giSmpLoopEnd[1085] = 1.42000
giSmpXfade[1085] = 0.350
giSmpAttack[1085] = 0.030
giSmpGain[1085] = 1.000
gSSmpFile[1086] = "Iowa_strings/cello/cello_ff_062_A.flac"
giSmpPitch[1086] = 62.050
giSmpLoopStart[1086] = 0.41744
giSmpLoopEnd[1086] = 1.58000
giSmpXfade[1086] = 0.040
giSmpAttack[1086] = 0.010
giSmpGain[1086] = 1.000
gSSmpFile[1087] = "Iowa_strings/cello/cello_ff_063_A.flac"
giSmpPitch[1087] = 62.865
giSmpLoopStart[1087] = 0.51766
giSmpLoopEnd[1087] = 1.36000
giSmpXfade[1087] = 0.350
giSmpAttack[1087] = 0.028
giSmpGain[1087] = 1.000
gSSmpFile[1088] = "Iowa_strings/cello/cello_ff_064_A.flac"
giSmpPitch[1088] = 64.198
giSmpLoopStart[1088] = 0.27739
giSmpLoopEnd[1088] = 1.00000
giSmpXfade[1088] = 0.040
giSmpAttack[1088] = 0.062
giSmpGain[1088] = 1.000
gSSmpFile[1089] = "Iowa_strings/cello/cello_ff_065_A.flac"
giSmpPitch[1089] = 65.219
giSmpLoopStart[1089] = 1.05658
giSmpLoopEnd[1089] = 1.90000
giSmpXfade[1089] = 0.060
giSmpAttack[1089] = 0.048
giSmpGain[1089] = 1.000
gSSmpFile[1090] = "Iowa_strings/cello/cello_ff_066_A.flac"
giSmpPitch[1090] = 65.964
giSmpLoopStart[1090] = 0.25864
giSmpLoopEnd[1090] = 1.34000
giSmpXfade[1090] = 0.350
giSmpAttack[1090] = 0.040
giSmpGain[1090] = 1.000
gSSmpFile[1091] = "Iowa_strings/cello/cello_ff_067_A.flac"
giSmpPitch[1091] = 67.106
giSmpLoopStart[1091] = 1.06147
giSmpLoopEnd[1091] = 1.90000
giSmpXfade[1091] = 0.060
giSmpAttack[1091] = 0.056
giSmpGain[1091] = 1.000
gSSmpFile[1092] = "Iowa_strings/cello/cello_ff_068_A.flac"
giSmpPitch[1092] = 67.890
giSmpLoopStart[1092] = 0.23753
giSmpLoopEnd[1092] = 1.62000
giSmpXfade[1092] = 0.250
giSmpAttack[1092] = 0.044
giSmpGain[1092] = 1.000
gSSmpFile[1093] = "Iowa_strings/cello/cello_ff_069_A.flac"
giSmpPitch[1093] = 69.061
giSmpLoopStart[1093] = 0.82286
giSmpLoopEnd[1093] = 1.40000
giSmpXfade[1093] = 0.040
giSmpAttack[1093] = 0.006
giSmpGain[1093] = 1.000
gSSmpFile[1094] = "Iowa_strings/cello/cello_ff_070_A.flac"
giSmpPitch[1094] = 69.778
giSmpLoopStart[1094] = 0.63778
giSmpLoopEnd[1094] = 1.52000
giSmpXfade[1094] = 0.250
giSmpAttack[1094] = 0.010
giSmpGain[1094] = 1.000
gSSmpFile[1095] = "Iowa_strings/cello/cello_ff_071_A.flac"
giSmpPitch[1095] = 70.747
giSmpLoopStart[1095] = 0.72136
giSmpLoopEnd[1095] = 1.46000
giSmpXfade[1095] = 0.250
giSmpAttack[1095] = 0.008
giSmpGain[1095] = 1.000
gSSmpFile[1096] = "Iowa_strings/cello/cello_ff_072_A.flac"
giSmpPitch[1096] = 71.792
giSmpLoopStart[1096] = 0.87896
giSmpLoopEnd[1096] = 1.78000
giSmpXfade[1096] = 0.040
giSmpAttack[1096] = 0.046
giSmpGain[1096] = 1.000
gSSmpFile[1097] = "Iowa_strings/cello/cello_ff_073_A.flac"
giSmpPitch[1097] = 72.939
giSmpLoopStart[1097] = 0.47984
giSmpLoopEnd[1097] = 1.50000
giSmpXfade[1097] = 0.060
giSmpAttack[1097] = 0.022
giSmpGain[1097] = 1.000
gSSmpFile[1098] = "Iowa_strings/cello/cello_ff_074_A.flac"
giSmpPitch[1098] = 74.153
giSmpLoopStart[1098] = 0.24120
giSmpLoopEnd[1098] = 0.84000
giSmpXfade[1098] = 0.150
giSmpAttack[1098] = 0.008
giSmpGain[1098] = 1.000
gSSmpFile[1099] = "Iowa_strings/cello/cello_ff_075_A.flac"
giSmpPitch[1099] = 75.019
giSmpLoopStart[1099] = 0.23766
giSmpLoopEnd[1099] = 1.38000
giSmpXfade[1099] = 0.100
giSmpAttack[1099] = 0.010
giSmpGain[1099] = 1.000
gSSmpFile[1100] = "Iowa_strings/cello/cello_ff_076_A.flac"
giSmpPitch[1100] = 76.286
giSmpLoopStart[1100] = 0.98098
giSmpLoopEnd[1100] = 1.56000
giSmpXfade[1100] = 0.100
giSmpAttack[1100] = 0.200
giSmpGain[1100] = 1.000
gSSmpFile[1101] = "Iowa_strings/cello/cello_ff_078_A.flac"
giSmpPitch[1101] = 77.599
giSmpLoopStart[1101] = 0.23923
giSmpLoopEnd[1101] = 1.12000
giSmpXfade[1101] = 0.040
giSmpAttack[1101] = 0.026
giSmpGain[1101] = 1.000
gSSmpFile[1102] = "Iowa_strings/cello/cello_ff_078_A.flac"
giSmpPitch[1102] = 77.599
giSmpLoopStart[1102] = 0.23923
giSmpLoopEnd[1102] = 1.12000
giSmpXfade[1102] = 0.040
giSmpAttack[1102] = 0.026
giSmpGain[1102] = 1.000
gSSmpFile[1103] = "Iowa_strings/cello/cello_ff_079_A.flac"
giSmpPitch[1103] = 78.881
giSmpLoopStart[1103] = 0.49980
giSmpLoopEnd[1103] = 1.36000
giSmpXfade[1103] = 0.040
giSmpAttack[1103] = 0.028
giSmpGain[1103] = 1.000
gSSmpFile[1104] = "Iowa_strings/cello/cello_ff_080_A.flac"
giSmpPitch[1104] = 80.429
giSmpLoopStart[1104] = 0.23943
giSmpLoopEnd[1104] = 1.42000
giSmpXfade[1104] = 0.040
giSmpAttack[1104] = 0.002
giSmpGain[1104] = 1.000
gSSmpFile[1105] = "Iowa_strings/cello/cello_ff_081_A.flac"
giSmpPitch[1105] = 81.070
giSmpLoopStart[1105] = 0.23837
giSmpLoopEnd[1105] = 0.68000
giSmpXfade[1105] = 0.100
giSmpAttack[1105] = 0.004
giSmpGain[1105] = 1.000

; -- LOAD THE RECORDINGS IN REAL TIME (see above) --

if (strcmp(getcfg(4), "1") == 0) then
it0    rtclock
inum   = 0
idx    = 0
while (idx < 1152) do
if (strlen(gSSmpFile[idx]) > 0) then
ifn    ftgenonce  20000 + idx, 0, 0, 1, gSSmpFile[idx], 0, 0, 1
inum   = inum + 1
endif
idx    = idx + 1
od
it1    rtclock
prints "Beethoven.orc: %d recordings loaded in %.1f s\n", inum, it1 - it0
endif
