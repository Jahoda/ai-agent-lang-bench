"""Tokenová náročnost reálného kódu: tracing API + SDK z oficiálních OpenTelemetry SDK.

Varianty:
  raw  – soubory tak, jak jsou (s komentáři a dokumentací), bez prázdných řádků
  code – bez komentářů a docstringů, bez prázdných řádků

Výstup: real/otel_results.json a tabulka na stdout. Claude tokeny přes `claude -p`
(jen s --claude), jinak jen o200k.
"""

import ast
import io
import json
import re
import sys
import tokenize
from pathlib import Path

sys.path.insert(0, str(Path(__file__).resolve().parent.parent))
import tiktoken  # noqa: E402

from claude_count import input_tokens  # noqa: E402

ROOT = Path(__file__).parent / "otel"
o200k = tiktoken.get_encoding("o200k_base").encode

GO_API = "go/trace/"
GO_SDK = "go/sdk/trace/"
JAVA_API = "java/api/all/src/main/java/io/opentelemetry/api/trace/"
JAVA_SDK = "java/sdk/trace/src/main/java/io/opentelemetry/sdk/trace/"
TS_API = "js/api/src/trace/"
TS_SDK = "js/packages/sdk-trace/src/"
PY_API = "python/opentelemetry-api/src/opentelemetry/trace/"
PY_SDK = "python/opentelemetry-sdk/src/opentelemetry/sdk/trace/"
PHP_API = "php/src/API/Trace/"
PHP_SDK = "php/src/SDK/Trace/"
RS_API = "rust/opentelemetry/src/trace/"
RS_SDK = "rust/opentelemetry-sdk/src/trace/"


def _p(prefix: str, names: str) -> list[str]:
    return [prefix + n for n in names.split()]


# Společné jádro tracingu: API (span, span context, trace state, flags, tracer, provider, noop),
# W3C trace context propagátor, SDK (provider, tracer, span, limity, události, odkazy,
# ID generátor), samplery always on/off + parent-based + ratio, procesory simple/batch/multi/noop
# a rozhraní exportéru. Vynecháno: self-observability, experimentální/kompozitní samplery,
# potlačování spanů, konfigurace z env a továrny, konkrétní exportéry, platformní duplikáty.
CORE = {
    "Go": _p(GO_API, "config.go context.go hex.go nonrecording.go noop.go noop/noop.go provider.go "
             "span.go trace.go tracer.go tracestate.go embedded/embedded.go")
    + ["go/propagation/trace_context.go"]
    + _p(GO_SDK, "batch_span_processor.go event.go evictedqueue.go id_generator.go link.go provider.go "
         "sampling.go simple_span_processor.go snapshot.go span.go span_exporter.go span_limits.go "
         "span_processor.go tracer.go"),
    "Java": _p(JAVA_API, "ArrayBasedTraceState.java ArrayBasedTraceStateBuilder.java DefaultTracer.java "
               "DefaultTracerBuilder.java DefaultTracerProvider.java ImmutableTraceFlags.java "
               "PropagatedSpan.java Span.java SpanBuilder.java SpanContext.java SpanContextKey.java "
               "SpanId.java SpanKind.java StatusCode.java TraceFlags.java TraceId.java TraceState.java "
               "TraceStateBuilder.java Tracer.java TracerBuilder.java TracerProvider.java "
               "propagation/W3CTraceContextPropagator.java propagation/internal/W3CTraceContextEncoding.java")
    + _p(JAVA_SDK, "AnchoredClock.java IdGenerator.java MultiSpanProcessor.java NoopSpanProcessor.java "
         "RandomIdGenerator.java ReadWriteSpan.java ReadableSpan.java SdkSpan.java SdkSpanBuilder.java "
         "SdkTracer.java SdkTracerBuilder.java SdkTracerProvider.java SdkTracerProviderBuilder.java "
         "SpanLimits.java SpanLimitsBuilder.java SpanProcessor.java SpanWrapper.java "
         "TracerSharedState.java data/DelegatingSpanData.java data/EventData.java "
         "data/ExceptionEventData.java data/ImmutableEventData.java data/ImmutableExceptionEventData.java "
         "data/ImmutableLinkData.java data/ImmutableStatusData.java data/LinkData.java data/SpanData.java "
         "data/StatusData.java export/BatchSpanProcessor.java export/BatchSpanProcessorBuilder.java "
         "export/MultiSpanExporter.java export/NoopSpanExporter.java export/SimpleSpanProcessor.java "
         "export/SimpleSpanProcessorBuilder.java export/SpanExporter.java samplers/AlwaysOffSampler.java "
         "samplers/AlwaysOnSampler.java samplers/ImmutableSamplingResult.java "
         "samplers/ParentBasedSampler.java samplers/ParentBasedSamplerBuilder.java samplers/Sampler.java "
         "samplers/SamplingDecision.java samplers/SamplingResult.java "
         "samplers/TraceIdRatioBasedSampler.java"),
    "TypeScript": _p(TS_API, "NonRecordingSpan.ts NoopTracer.ts NoopTracerProvider.ts Sampler.ts "
                     "SamplingResult.ts SpanOptions.ts attributes.ts context-utils.ts "
                     "internal/tracestate-impl.ts internal/tracestate-validators.ts internal/utils.ts "
                     "invalid-span-constants.ts link.ts span.ts span_context.ts span_kind.ts "
                     "spancontext-utils.ts status.ts trace_flags.ts trace_state.ts tracer.ts "
                     "tracer_options.ts tracer_provider.ts")
    + ["js/packages/opentelemetry-core/src/trace/W3CTraceContextPropagator.ts",
       "js/packages/opentelemetry-core/src/trace/TraceState.ts"]
    + _p(TS_SDK, "IdGenerator.ts MultiSpanProcessor.ts Sampler.ts Span.ts SpanProcessor.ts TimedEvent.ts "
         "Tracer.ts TracerProvider.ts enums.ts types.ts export/BatchSpanProcessorBase.ts "
         "export/NoopSpanProcessor.ts export/ReadableSpan.ts export/SimpleSpanProcessor.ts "
         "export/SpanExporter.ts platform/node/RandomIdGenerator.ts "
         "platform/node/export/BatchSpanProcessor.ts sampler/AlwaysOffSampler.ts "
         "sampler/AlwaysOnSampler.ts sampler/ParentBasedSampler.ts sampler/TraceIdRatioBasedSampler.ts"),
    "Python": _p(PY_API, "__init__.py span.py status.py propagation/__init__.py propagation/tracecontext.py")
    + _p(PY_SDK, "__init__.py export/__init__.py id_generator.py sampling.py"),
    "PHP": _p(PHP_API, "NonRecordingSpan.php NoopSpanBuilder.php NoopTracer.php NoopTracerProvider.php "
              "Span.php SpanBuilderInterface.php SpanContext.php SpanContextInterface.php "
              "SpanContextValidator.php SpanInterface.php SpanKind.php StatusCode.php TraceFlags.php "
              "TraceState.php TraceStateInterface.php TracerInterface.php TracerProviderInterface.php "
              "Propagation/TraceContextPropagator.php Propagation/TraceContextValidator.php")
    + _p(PHP_SDK, "Event.php EventInterface.php IdGeneratorInterface.php ImmutableSpan.php Link.php "
         "LinkInterface.php NonRecordingSpan.php NoopTracerProvider.php RandomIdGenerator.php "
         "RandomTraceIdGeneratorInterface.php ReadWriteSpanInterface.php ReadableSpanInterface.php "
         "Sampler/AlwaysOffSampler.php Sampler/AlwaysOnSampler.php Sampler/ParentBased.php "
         "Sampler/TraceIdRatioBasedSampler.php SamplerInterface.php SamplingResult.php Span.php "
         "SpanBuilder.php SpanDataInterface.php SpanExporterInterface.php SpanLimits.php "
         "SpanLimitsBuilder.php SpanProcessor/BatchSpanProcessor.php "
         "SpanProcessor/BatchSpanProcessorBuilder.php SpanProcessor/MultiSpanProcessor.php "
         "SpanProcessor/NoopSpanProcessor.php SpanProcessor/SimpleSpanProcessor.php "
         "SpanProcessorInterface.php StatusData.php StatusDataInterface.php Tracer.php TracerProvider.php "
         "TracerProviderBuilder.php TracerProviderInterface.php TracerSharedState.php"),
    "Rust": _p(RS_API, "context.rs mod.rs noop.rs span.rs span_context.rs trace_state.rs tracer.rs "
               "tracer_provider.rs")
    + ["rust/opentelemetry-sdk/src/propagation/trace_context.rs"]
    + _p(RS_SDK, "config.rs events.rs export.rs id_generator/mod.rs links.rs mod.rs provider.rs sampler.rs "
         "sampler/probability.rs span.rs span_limit.rs span_processor.rs tracer.rs"),
}
SOURCES = CORE


def files(lang: str) -> list[Path]:
    paths = [ROOT / p for p in CORE[lang]]
    missing = [p for p in paths if not p.exists()]
    if missing:
        raise FileNotFoundError(missing)
    return paths


def strip_rust_tests(src: str) -> str:
    """Odstraní položky označené #[cfg(test)] / #[cfg(all(test, …))] včetně jejich těla."""
    out, i = [], 0
    pattern = re.compile(r"#\[cfg\((?:all\()?test\b[^\]]*\]")
    while m := pattern.search(src, i):
        start = m.start()
        # Atributy na řádcích těsně před #[cfg(test)] patří ke stejné položce.
        while prev := re.search(r"\n[ \t]*#\[[^\n]*\][ \t]*\n[ \t]*$", src[i:start]):
            start = i + prev.start() + 1
        out.append(src[i:start])
        j = src.find("{", m.end())
        semi = src.find(";", m.end())
        if semi != -1 and (j == -1 or semi < j):
            i = semi + 1
            continue
        depth = 0
        for k in range(j, len(src)):
            depth += {"{": 1, "}": -1}.get(src[k], 0)
            if depth == 0:
                i = k + 1
                break
    out.append(src[i:])
    return "".join(out)


RUST_CHAR = re.compile(r"'(?:\\u\{[0-9a-fA-F]+\}|\\.|[^\\'\n])'")


def strip_c_like(src: str, lang: str) -> str:
    """Odstraní // a /* */ komentáře (PHP i #), řetězce ponechá beze změny."""
    out, i, n = [], 0, len(src)
    quotes = {'"', "'", "`"} if lang in ("Go", "TypeScript") else {'"', "'"}
    while i < n:
        c = src[i]
        if src.startswith("//", i) or (lang == "PHP" and c == "#" and not src.startswith("#[", i)):
            while i < n and src[i] != "\n":
                i += 1
            continue
        if src.startswith("/*", i):
            end = src.find("*/", i + 2)
            i = n if end == -1 else end + 2
            continue
        if c == "'" and lang == "Rust":
            m = RUST_CHAR.match(src, i)
            if not m:  # lifetime, ne znak
                out.append(c)
                i += 1
                continue
            out.append(m.group())
            i = m.end()
            continue
        if c in quotes:
            j = i + 1
            while j < n and src[j] != c:
                j += 2 if src[j] == "\\" and c != "`" else 1
            out.append(src[i : j + 1])
            i = j + 1
            continue
        out.append(c)
        i += 1
    return "".join(out)


def strip_python(src: str) -> str:
    """Odstraní komentáře a samostatné dokumentační řetězce; prázdné tělo nahradí `pass`."""
    lines = src.splitlines(keepends=True)
    drop: set[int] = set()
    insert_pass: dict[int, str] = {}
    for node in ast.walk(ast.parse(src)):
        for field in ("body", "orelse", "finalbody"):
            body = getattr(node, field, None)
            if not isinstance(body, list) or not body or not isinstance(body[0], ast.stmt):
                continue
            docs = [s for s in body if isinstance(s, ast.Expr) and isinstance(s.value, ast.Constant)
                    and isinstance(s.value.value, str)]
            for d in docs:
                drop.update(range(d.lineno - 1, d.end_lineno))
            if docs and len(docs) == len(body) and not isinstance(node, ast.Module):
                first = docs[0]
                insert_pass[first.lineno - 1] = " " * first.col_offset + "pass\n"
    cuts: dict[int, int] = {}
    for tok in tokenize.generate_tokens(io.StringIO(src).readline):
        if tok.type == tokenize.COMMENT:
            cuts[tok.start[0] - 1] = tok.start[1]
    out = []
    for idx, line in enumerate(lines):
        if idx in insert_pass:
            out.append(insert_pass[idx])
        if idx in drop:
            continue
        out.append(line[: cuts[idx]] + "\n" if idx in cuts else line)
    return "".join(out)


def normalize(text: str) -> str:
    return "\n".join(l.rstrip() for l in text.splitlines() if l.strip()) + "\n"


def variants(lang: str) -> dict[str, str]:
    raw, code = [], []
    for f in files(lang):
        src = f.read_text()
        if lang == "Rust":
            src = strip_rust_tests(src)
        raw.append(normalize(src))
        code.append(normalize(strip_python(src) if lang == "Python" else strip_c_like(src, lang)))
    return {"raw": "".join(raw), "code": "".join(code)}


def main() -> None:
    use_claude = "--claude" in sys.argv
    if use_claude:
        baseline = input_tokens("x")
    results = {}
    for lang in SOURCES:
        v = variants(lang)
        r = {"files": len(files(lang))}
        for name, text in v.items():
            r[f"{name}_lines"] = text.count("\n")
            r[f"{name}_o200k"] = len(o200k(text))
            if use_claude:
                r[f"{name}_claude"] = input_tokens("x\n" + text) - baseline
                print(f"  {lang} {name}: {r[f'{name}_claude']}", file=sys.stderr)
        results[lang] = r
    out = Path(__file__).parent / ("otel_results.json" if use_claude else "otel_preview.json")
    out.write_text(json.dumps(results, indent=2))
    keys = [k for k in next(iter(results.values())) if k != "files"]
    print("| Jazyk | soubory | " + " | ".join(keys) + " |")
    print("|" + "---|" * (len(keys) + 2))
    for lang, r in results.items():
        print(f"| {lang} | {r['files']} | " + " | ".join(str(r[k]) for k in keys) + " |")


if __name__ == "__main__":
    main()
