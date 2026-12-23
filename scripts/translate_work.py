"""Offline worker. Read a bounded JSON batch from stdin, write only JSON to stdout."""
import json
import re
import sys
import textwrap
from pathlib import Path
from collections import defaultdict

import ctranslate2
import sentencepiece as sp
from lingua import Language, LanguageDetectorBuilder

root = Path(sys.prefix).parent
languages = {Language.ENGLISH: "en", Language.FRENCH: "fr", Language.SPANISH: "es"}
detector = LanguageDetectorBuilder.from_languages(*languages).build()


def translate_batch(strings, pair):
    folder, = (root / pair).glob("*/*.model")
    if folder.name == "bpe.model":
        from sacremoses import MosesTokenizer, MosesDetokenizer
        from subword_nmt.apply_bpe import BPE
        with folder.open(encoding="utf8") as f:
            encoder = BPE(f)
        tokenizer = MosesTokenizer(lang=pair[:2])
        detokenizer = MosesDetokenizer(lang=pair[2:])
        tokens = [encoder.segment_tokens(tokenizer.tokenize(s, escape=False)) for s in strings]
        def decode(row):
            return detokenizer.detokenize(" ".join(row).replace("@@ ", "").split())
    else:
        tokenizer = sp.SentencePieceProcessor(model_file=str(folder))
        tokens = [tokenizer.encode(s, out_type=str) for s in strings]
        def decode(row):
            return "".join(row).replace("▁", " ").strip()
    engine = ctranslate2.Translator(str(folder.parent / "model"), device="cpu",
                                   compute_type="default", intra_threads=2)
    if any(len(row) > 480 for row in tokens):
        raise ValueError("Input too long")
    outputs = engine.translate_batch(tokens, beam_size=3, max_batch_size=8,
                                     max_input_length=480, no_repeat_ngram_size=4,
                                     max_decoding_length=min(600, 3 * max(map(len, tokens)) + 15))
    return [decode(row.hypotheses[0]) for row in outputs]


def translate(texts, target):
    groups = defaultdict(list)
    for i, text in enumerate(texts):
        scores = detector.compute_language_confidence_values(text)
        source = languages[scores[0].language]
        if source != target and scores[0].value - scores[1].value >= 0.1:
            groups[source].append(i)
    result = texts.copy()
    for source, indices in groups.items():
        pieces = [[chunk for sentence in re.split(r'(?<=[.!?])\s+|\n+', texts[i])
                   for chunk in textwrap.wrap(sentence, width=300)] for i in indices]
        segments = [s for row in pieces for s in row if s]
        pairs = [source + target] if "en" in (source, target) else [source + "en", "en" + target]
        for pair in pairs:
            segments = translate_batch(segments, pair)
        output = iter(segments)
        for i, row in zip(indices, pieces):
            value = " ".join(next(output) for s in row if s)
            # Never silently change a quantity or deadline.
            if value and re.findall(r'\d+', value) == re.findall(r'\d+', texts[i]):
                result[i] = value
    return result


if __name__ == "__main__":
    request = json.loads(sys.stdin.buffer.read())
    print(json.dumps(translate(request["texts"], request["target"])))
