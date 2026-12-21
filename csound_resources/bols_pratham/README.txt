Spoken bols for the Bol Processor (BP3)
=======================================

These 12 sound files are syllables of tabla bols (dha, ti, ge, na, dhee, ta, ke, tee, and the parts of tr = ti-ra and kt = ki-ta).
They are played by "dhati.orc" (Csound, "-cs.dhati") and "dhati.scd" (SuperCollider, "-sc.dhati") in the example grammar "-gr.dhati".

Distribution notice
-------------------
The syllables were cut from phrases spoken by the neural speech synthesiser Piper (https://github.com/rhasspy/piper)
with the voice "hi_IN-pratham-medium" (https://huggingface.co/rhasspy/piper-voices, Hindi, trained by https://github.com/PravalX).
The licence of that voice is Creative Commons Attribution-NonCommercial-ShareAlike 4.0 International (CC BY-NC-SA 4.0):
http://creativecommons.org/licenses/by-nc-sa/4.0/

Changes made: each phrase was cut into syllables at the phoneme alignments given by Piper, one occurrence of each syllable was kept,
its level was normalised, and it was resampled from 22050 to 44100 Hz.

These sound files are distributed under the same licence (CC BY-NC-SA 4.0): they may be shared and adapted for non-commercial purposes,
giving the same credit, and works made from them must be shared under the same licence.

How they were made
------------------
The script "make_syllables.py" of this folder made them from the grammar "-gr.dhati".
See the page https://bolprocessor.org/speech-synthesis/ for the method and for making syllables with other voices.
