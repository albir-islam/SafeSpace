from __future__ import annotations

import argparse
from dataclasses import dataclass
from pathlib import Path

import numpy as np

try:
    import av  # type: ignore
    from av.audio.resampler import AudioResampler  # type: ignore
except Exception as exc:  # pragma: no cover
    raise SystemExit(
        "Missing dependency 'av' (PyAV). Install with: pip install av"
    ) from exc

try:
    from faster_whisper import WhisperModel  # type: ignore
except Exception as exc:  # pragma: no cover
    raise SystemExit(
        "Missing dependency 'faster-whisper'. Install with: pip install faster-whisper"
    ) from exc


@dataclass(frozen=True)
class Segment:
    start: float
    end: float
    text: str


def format_srt_timestamp(seconds: float) -> str:
    if seconds < 0:
        seconds = 0.0
    ms_total = int(round(seconds * 1000.0))
    ms = ms_total % 1000
    s_total = ms_total // 1000
    s = s_total % 60
    m_total = s_total // 60
    m = m_total % 60
    h = m_total // 60
    return f"{h:02d}:{m:02d}:{s:02d},{ms:03d}"

def decode_audio_to_mono_16khz_float32(path: Path) -> np.ndarray:
    container = av.open(str(path))
    audio_stream = next((s for s in container.streams if s.type == "audio"), None)
    if audio_stream is None:
        raise SystemExit(f"No audio stream found in file: {path}")

    resampler = AudioResampler(format="flt", layout="mono", rate=16000)

    chunks: list[np.ndarray] = []
    for packet in container.demux(audio_stream):
        for frame in packet.decode():
            resampled = resampler.resample(frame)
            if resampled is None:
                continue
            frames = resampled if isinstance(resampled, list) else [resampled]
            for out_frame in frames:
                arr = out_frame.to_ndarray()
                # For mono, PyAV typically returns shape (1, n). Flatten to (n,)
                arr = np.asarray(arr, dtype=np.float32).reshape(-1)
                if arr.size:
                    chunks.append(arr)

    if not chunks:
        return np.zeros((0,), dtype=np.float32)
    return np.concatenate(chunks)


def transcribe(audio_path: Path, model_name: str, language: str | None) -> list[Segment]:
    audio = decode_audio_to_mono_16khz_float32(audio_path)
    if audio.size == 0:
        raise SystemExit("Decoded audio is empty.")

    model = WhisperModel(model_name, device="cpu", compute_type="int8")

    segments_iter, _info = model.transcribe(
        audio,
        language=language,
        vad_filter=True,
        beam_size=5,
    )

    segments: list[Segment] = []
    for seg in segments_iter:
        text = (seg.text or "").strip()
        if not text:
            continue
        segments.append(Segment(start=float(seg.start), end=float(seg.end), text=text))
    return segments


def write_srt(segments: list[Segment], output_path: Path) -> None:
    lines: list[str] = []
    for idx, seg in enumerate(segments, start=1):
        lines.append(str(idx))
        lines.append(
            f"{format_srt_timestamp(seg.start)} --> {format_srt_timestamp(seg.end)}"
        )
        lines.append(seg.text)
        lines.append("")

    output_path.write_text("\n".join(lines), encoding="utf-8")


def main() -> int:
    parser = argparse.ArgumentParser(
        description="Transcribe an MP3 and write subtitles (.srt) without needing ffmpeg."
    )
    parser.add_argument(
        "audio_file",
        type=Path,
        help="Path to the audio file (mp3).",
    )
    parser.add_argument(
        "--model",
        default="small",
        help="Whisper model name (tiny, base, small, medium, large-v3, etc). Default: small",
    )
    parser.add_argument(
        "--language",
        default=None,
        help="Language code (e.g., en). If omitted, auto-detect.",
    )
    parser.add_argument(
        "--out",
        type=Path,
        default=None,
        help="Output .srt path. Default: alongside audio with .srt extension.",
    )

    args = parser.parse_args()

    audio_path: Path = args.audio_file
    if not audio_path.exists():
        raise SystemExit(f"Audio file not found: {audio_path}")

    out_path: Path = args.out or audio_path.with_suffix(".srt")

    segments = transcribe(audio_path, model_name=args.model, language=args.language)
    if not segments:
        raise SystemExit("No speech detected / no segments produced.")

    write_srt(segments, out_path)
    print(f"Wrote subtitles: {out_path}")
    return 0


if __name__ == "__main__":
    raise SystemExit(main())
