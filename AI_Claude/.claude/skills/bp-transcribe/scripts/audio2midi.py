"""audio2midi.py AUDIO OUT.mid MODEL: solo piano transcription (notes, velocities, pedal)
with the model of Kong et al. (piano_transcription_inference, ByteDance), on the CPU.
Part of the AI agent package (skill bp-transcribe). Run by bptranscribe.py with the
Python of the audio environment made by 'bptranscribe.py --setup-audio'."""
import sys
import time
import librosa
from piano_transcription_inference import PianoTranscription, sample_rate

audio, _ = librosa.load(sys.argv[1], sr=sample_rate, mono=True)
print('audio: %.1f s' % (len(audio) / sample_rate), flush=True)
t = time.time()
PianoTranscription(device='cpu', checkpoint_path=sys.argv[3]).transcribe(audio, sys.argv[2])
print('transcription: %.0f s' % (time.time() - t))
