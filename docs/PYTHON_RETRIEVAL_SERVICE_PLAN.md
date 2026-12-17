# smart-ai-retrieval — Python Service Plan

Status: approved to start · Date: 2026-10-23 · Owner: Subodh Kumar

This document is self-contained. It is the starting brief for a new repository, `smart-ai-retrieval`, a standalone Python service used by the Laravel package `subodh/smart-ai-assistant` (the "Soniya" support widget for MaddoxPay). You do not need the Laravel code to start, but section 13 lists what the Laravel side will add.

---

## 1. Goal

Given a user's support message (already redacted), find **which curated FAQ answer or document passage matches it, and how confident we are**. Return ids and scores; return nothing when unsure.

The current PHP matcher (substring + keyword match) answered **4.4%** of a 158-query eval set of real-style queries (Hinglish, typos, paraphrases, error codes). This service exists to fix that.

### In scope
- Multilingual retrieval (English, Hindi in Devanagari, Hinglish in Latin script, typos, error codes like `U16`, `ER0097`, `50035`).
- Hybrid search: dense embeddings + BM25 (words) + BM25 (character n-grams), fused, reranked, thresholded.
- Index sync endpoints so Laravel can push FAQ entries and document chunks.
- Document text extraction (PDF incl. scanned/OCR, DOCX, XLSX/CSV, TXT/MD, HTML) and chunking.
- An evaluation harness that every change is measured against.
- **Two switches, off by default, built so turning them on needs no redesign:**
  - `VECTOR_STORE=memory|qdrant` — in-process vector index (default) or Qdrant.
  - `LLM_ENABLED=false|true` — a multi-provider LLM orchestrator for writing answers from passages.

### Out of scope (stays in Laravel, never here)
- User identity, authorization, conversations, rate limits, LLM daily caps.
- Input guards (greeting/abuse/vague), escalation and tickets.
- Transaction or any other host business data (the Laravel `DataTool`s own that).
- PII redaction (Laravel's `Redactor` runs **before** calling this service). This service must still never log raw text (section 14).
- Storing the source of truth for FAQ entries or documents (Laravel's DB owns them; this service owns only the index).

---

## 2. Fixed decisions

| # | Decision | Reason |
|---|---|---|
| D1 | Separate repo and process; Laravel calls it over HTTP | Different runtime, models must stay loaded in memory, independent releases, reusable by other hosts |
| D2 | Runs on the **existing MaddoxPay AWS server** (`ap-south-1`, 15 GB RAM) in Docker, bound to `127.0.0.1` only, with CPU/RAM limits | No added cost; limits protect production; data stays in India |
| D3 | Retrieval first; **no LLM in production** until a later decision | Curated answers are safer for payments; LLM on this CPU server would compete with production |
| D4 | Return **ids + scores**, never answer text | Laravel owns the content; the service can never show text Laravel didn't approve |
| D5 | FAQ: index **question variants**, return the entry id | One answer, many phrasings — the cheapest accuracy gain for Hinglish |
| D6 | "No confident match" is a first-class result | A wrong answer in a payments product is worse than escalating |
| D7 | Every change is judged by the eval harness on a held-out test split | Prevents tuning to the same 158 queries |
| D8 | Optional features are switches with lazy imports and optional dependency groups | Off means not loaded, not installed in the default image, zero cost |
| D9 | Laravel fails open: timeout/error → falls back to its PHP sources / escalation | The widget never breaks because this service is down |

---

## 3. Architecture

```
 Browser widget
      │
 Laravel host + package (orchestrator)                       smart-ai-retrieval (this repo)
 ───────────────────────────────────────                     ──────────────────────────────────────────
 guards → explicit escalation → data tools                   FastAPI (1 worker, thread pool)
   → HttpKnowledgeSource ───── POST /v1/search ───────────►    normalise → retrievers → fuse → rerank → threshold
   → HttpPassageSource   ─────  (redacted text, token)          │            │
   → [later] HttpAnswerGenerator ── POST /v1/answer ──────►    │      VectorStore: memory (default) | qdrant
   → fallback / escalation                                      │      BM25 word + BM25 char-ngram (always local)
                                                                 └─ LLM orchestrator (LLM_ENABLED=false → 503)
 seed-kb / ingest / reindex ── PUT /v1/index/* ────────────►   index on /data volume
 ingest (files)             ── POST /v1/documents/extract ─►   extract + OCR + chunk → chunks back to Laravel
```

Process model: one Uvicorn worker (each worker loads its own copy of the models — more workers multiply RAM). CPU-bound inference runs in a bounded thread pool (`INFERENCE_THREADS`, default 2).

---

## 4. Tech stack

| Concern | Choice | License |
|---|---|---|
| Language | Python 3.12 | — |
| API | FastAPI + Pydantic v2 + pydantic-settings, Uvicorn | MIT / BSD |
| Dense embeddings | `BAAI/bge-m3` via `sentence-transformers` (torch **CPU** wheels) | MIT |
| Small fallback model | `intfloat/multilingual-e5-small` | MIT |
| Reranker | `BAAI/bge-reranker-v2-m3` (cross-encoder) | Apache-2.0 |
| BM25 | `bm25s` | MIT |
| Vector store (default) | numpy matrix, exact cosine (data is small: < 10k vectors) | BSD |
| Vector store (switch) | Qdrant (`qdrant-client`, container) | Apache-2.0 |
| PDF text | `pdfplumber` / `pdfminer.six` | MIT |
| OCR | Tesseract (`hin+eng`) via `pytesseract`; `ocrmypdf` optional | Apache-2.0 / MPL-2.0 |
| DOCX / XLSX | `python-docx`, `openpyxl` | MIT |
| HTML | `beautifulsoup4` + `lxml` | MIT / BSD |
| LLM (switch) | Provider adapters over `httpx`; Ollama first | — |
| Tests | pytest, httpx test client | — |
| Lint/format | ruff, mypy (strict on `app/core`) | — |

Avoid PyMuPDF (AGPL) unless a commercial license is bought. Model choices are **starting points**: M2/M3 compare them on the eval set and keep whatever wins within the latency budget.

---

## 5. Repository layout

```
smart-ai-retrieval/
├── app/
│   ├── main.py                 # FastAPI app, lifespan: load models + index
│   ├── config.py               # Settings (env vars, section 12)
│   ├── auth.py                 # bearer token check (constant-time)
│   ├── api/
│   │   ├── search.py           # POST /v1/search
│   │   ├── index.py            # PUT/DELETE /v1/index/*
│   │   ├── documents.py        # POST /v1/documents/extract
│   │   ├── answer.py           # POST /v1/answer (LLM switch)
│   │   └── health.py           # /health, /ready, /v1/info
│   ├── core/
│   │   ├── normalise.py        # Unicode NFC, lowercase, nukta, punctuation, error-code tokens
│   │   ├── tokenise.py         # word tokens (Latin + Devanagari), char n-grams
│   │   ├── retrievers/
│   │   │   ├── dense.py
│   │   │   ├── bm25_words.py
│   │   │   └── bm25_chars.py
│   │   ├── fusion.py           # Reciprocal Rank Fusion
│   │   ├── rerank.py
│   │   ├── decide.py           # thresholds → decision
│   │   └── pipeline.py         # the search pipeline (section 8)
│   ├── stores/
│   │   ├── base.py             # VectorStore protocol
│   │   ├── memory.py           # default
│   │   └── qdrant.py           # switch (import only when selected)
│   ├── index/
│   │   ├── models.py           # FaqEntry, Variant, Chunk
│   │   ├── manager.py          # build, atomic swap, persist, load
│   │   └── snapshot.py         # on-disk format, version + checksum
│   ├── documents/
│   │   ├── extractors/         # pdf.py, ocr.py, docx.py, xlsx.py, csv.py, text.py, html.py
│   │   └── chunker.py          # port of the PHP TextChunker rules
│   ├── llm/                    # switch; nothing here is imported when LLM_ENABLED=false
│   │   ├── base.py             # LLMProvider protocol, ProviderResult
│   │   ├── router.py           # ordered fallback chain, timeouts, circuit breaker
│   │   ├── prompt.py           # grounded-answer prompt + JSON schema
│   │   ├── validate.py         # output checks (section 10.4)
│   │   └── providers/
│   │       ├── fake.py         # tests
│   │       ├── ollama.py       # first real provider
│   │       └── openai_compat.py  # vLLM / LM Studio / hosted OpenAI-compatible APIs
│   └── logging.py              # JSON logs, no raw text
├── eval/
│   ├── data/                   # kb.csv, variants.csv, eval.csv (git-ignored if sensitive)
│   ├── run.py                  # python -m eval.run --split dev
│   ├── metrics.py
│   └── reports/                # JSON + Markdown per run
├── scripts/
│   ├── download_models.py      # used at image build time
│   └── import_kb_seed.py       # kb_seed.csv → eval/data/kb.csv
├── tests/
├── Dockerfile
├── docker-compose.yml
├── pyproject.toml              # extras: [ocr], [qdrant], [llm], [dev]
└── README.md
```

---

## 6. Data model

All ids are **Laravel's ids** (integers or strings). The service never invents ids.

```python
FaqEntry:  id, domain, question, variants: list[Variant], status ("active"), updated_at
Variant:   text, lang ("en" | "hi" | "hi-Latn" | "mixed"), source ("seed" | "curated" | "from_logs")
Chunk:     id, document_id, document_title, version, domain, audience ("public" | "users"),
           heading (path, nullable), content, position
```

- The FAQ **question** is indexed as one more variant.
- **Answers are not indexed** in v1 (they are long and mix topics; they add noise). M3 may test indexing a short answer summary as an extra field; keep it only if eval improves.
- Starting data: `kb_seed.csv` (columns `Que`, `Ans Eng`, `Ans Hin`, ~60 entries). Each entry needs **5–10 variants** (Hinglish, Hindi, short forms, typos, bare error codes) written by the team from dev-set misses and real conversations — **never from the test split**.

---

## 7. API (v1)

All endpoints except `/health` and `/ready` require `Authorization: Bearer <SERVICE_TOKEN>`. JSON in, JSON out. Errors: `{"error": {"code": "...", "message": "..."}}`.

### 7.1 `POST /v1/search`

Request:
```json
{
  "text": "2fa fail ho raha hai laptop pe",
  "kinds": ["faq", "passage"],
  "domain": "AEPS",
  "audiences": ["public", "users"],
  "limit": 3,
  "locale": "hi-Latn",
  "debug": false
}
```
- `domain` optional (null = all). `audiences` only filters passages. `locale` is a hint, not a filter.
- `text` max 1000 chars (same as Laravel).

Response:
```json
{
  "decision": "answer",
  "results": [
    {"kind": "faq", "id": 2, "score": 0.93, "matched": "variant", "band": "high"},
    {"kind": "faq", "id": 24, "score": 0.41, "matched": "question", "band": "low"}
  ],
  "model": {"dense": "bge-m3", "reranker": "bge-reranker-v2-m3", "index_version": "2026-10-23T10:12:00Z#a1b2"},
  "took_ms": 212
}
```
- `decision`: `answer` (top result ≥ answer threshold), `ambiguous` (top two close and both above the low threshold — Laravel may ask the user to choose or escalate), `none` (nothing above the low threshold).
- `band`: `high` / `medium` / `low` relative to calibrated thresholds, so Laravel can log and tune without knowing raw score scales.
- `debug: true` (only when `ALLOW_DEBUG=true`) adds per-retriever ranks and scores for eval/tuning.

### 7.2 Index sync

| Method | Path | Body | Notes |
|---|---|---|---|
| `PUT` | `/v1/index/faq` | `{"entries": [FaqEntry...], "mode": "replace"}` | Full snapshot; builds a new index and swaps atomically |
| `PUT` | `/v1/index/faq/{id}` | `FaqEntry` | Upsert one |
| `DELETE` | `/v1/index/faq/{id}` | — | Remove one |
| `PUT` | `/v1/index/passages` | `{"document_id": 7, "version": 3, "chunks": [Chunk...]}` | Replaces all chunks of that document |
| `DELETE` | `/v1/index/passages/{document_id}` | — | Archive/remove a document |
| `GET` | `/v1/index/stats` | — | Counts, index version, last build time |

Single upserts rebuild the BM25 indexes and embed only the changed texts; at this data size a rebuild takes seconds. Writes are serialised with a lock; searches always read the last complete index (copy-on-write swap). The index is persisted to `/data/index/<version>/` and loaded at startup.

### 7.3 `POST /v1/documents/extract`

`multipart/form-data`: `file`, optional `ocr` (`auto` | `force` | `off`, default `auto`), optional `chunk_size` (default 1500).

Response:
```json
{
  "mime": "application/pdf",
  "pages": 12,
  "ocr_used": true,
  "chunks": [{"position": 0, "heading": "AEPS > 2FA", "content": "..."}],
  "warnings": ["page 4: low OCR confidence"]
}
```
The service does **not** store the file or the chunks here. Laravel stores the chunks (it owns versions, audience, archiving) and then calls `PUT /v1/index/passages`. Max upload size: `MAX_UPLOAD_MB` (default 20).

### 7.4 `POST /v1/answer` (LLM switch)

With `LLM_ENABLED=false` it always returns **503** `{"error": {"code": "llm_disabled"}}`, and Laravel keeps its `null` driver. Contract (stable now, so the Laravel `HttpAnswerGenerator` can be written against it later):

Request:
```json
{
  "question": "redacted question",
  "language": {"code": "hi", "label": "Hindi"},
  "passages": [{"id": 101, "title": "AEPS Guide", "heading": "2FA", "content": "..."}],
  "max_chars": 900
}
```
Response (maps 1:1 to Laravel's `GeneratedAnswer`):
```json
{"answerable": true, "text": "...", "source_ids": [101], "provider": "ollama:qwen2.5:7b-instruct", "took_ms": 4200}
```

### 7.5 Health and info

- `GET /health` → 200 when the process is up.
- `GET /ready` → 200 only when models **and** an index are loaded; 503 otherwise.
- `GET /v1/info` (auth) → versions, enabled switches, model names, thresholds, index stats.

---

## 8. Retrieval pipeline

```
text
 → normalise: NFC, lowercase, strip zero-width chars, unify Devanagari nukta forms,
              keep error codes intact (u16, er0097, 10004, 50035), collapse spaces
 → [optional] query expansion: synonyms map (from host config) for BM25 only
 → [M4 experiment] transliteration: Hinglish → Devanagari as an extra query
 → candidates, filtered by domain / status / audience (top N each, N = 30):
       dense      (cosine on normalised embeddings)
       bm25_words (word tokens)
       bm25_chars (character 3–4-grams within words, catches "incompleate")
 → Reciprocal Rank Fusion (k = 60) → top 20 unique *entries*
       (several variants of one FAQ entry collapse to the entry's best rank)
 → cross-encoder rerank: (query, best-matching variant or chunk) → top 3
 → decide: thresholds calibrated on the dev split (section 9)
```

Rules:
- Exact error-code hit (the query contains a code that appears in exactly one entry) is passed to the reranker as a candidate even if fusion ranked it lower.
- Reranker input for a passage is `heading + "\n" + content` truncated to the model's max length.
- If the reranker is disabled (`RERANK_ENABLED=false`, for low-CPU fallback), the decision uses the fused score with its own calibrated thresholds.
- Embeddings for all indexed texts are computed at index time; a query costs one embedding + up to 20 reranker pairs.

Latency budget on the server (with the container CPU limit): **p95 ≤ 800 ms** for `/v1/search`. If it is missed: rerank fewer candidates (10), then switch to the small embedding model, then ONNX export.

---

## 9. Evaluation harness (built first)

### 9.1 Data files (`eval/data/`)
- `kb.csv` — `id, domain, question, answer_en, answer_hi` (from `kb_seed.csv`; once Laravel sync exists, exported from the Laravel DB so ids match).
- `variants.csv` — `entry_id, text, lang, source`.
- `eval.csv` — `query, expected, tags, split`
  - `expected`: an FAQ id, `none` (should escalate / out of scope), or `data_tool` (needs live transaction data; counted as correct when the service returns `none`).
  - `tags`: `hinglish`, `hindi`, `english`, `typo`, `paraphrase`, `error_code`, `multi_issue`.
  - `split`: `dev` (~70%) or `test` (~30%), stratified by tag. **Fixed once; never move queries between splits.**
- Source: the existing 158-query `kb_eval.csv`; grow to ~300 from widget conversations after launch.

### 9.2 Metrics (per split and per tag)
- recall@1, recall@3, recall@5, MRR — retrieval quality on queries with an expected id.
- **answered rate** — share of queries where `decision = answer`.
- **precision of answered** — share of answered queries where the top id is correct. **Primary safety metric.**
- **correct abstention** — share of `none` / `data_tool` queries that got `decision = none`.
- p50 / p95 latency.

### 9.3 Threshold calibration
On `dev`, choose the answer threshold that **maximises answered rate subject to precision ≥ 0.90** (target, adjustable), and a low threshold for `ambiguous`. Store thresholds in the index snapshot metadata. Report `test` only at milestone ends.

### 9.4 Commands
```bash
python -m eval.run --split dev --config configs/hybrid.yaml           # full report
python -m eval.run --split dev --ablation                             # BM25 / dense / hybrid / +rerank table
python -m eval.run --split test --baseline eval/reports/<previous>.json
```
Each run writes `eval/reports/<timestamp>.json` and `.md` with the config, model versions and every miss (query, expected, got, scores). The baseline to beat is **4.4% answered** (PHP matcher).

---

## 10. Switches

### 10.1 Pattern
Each switch has: an env flag, a protocol in `app/core` or `app/llm/base.py`, implementations imported **only inside the factory** when selected, and an optional dependency group in `pyproject.toml`. The default Docker image installs no optional groups except `[ocr]`.

### 10.2 Vector store — `VECTOR_STORE=memory|qdrant`

```python
class VectorStore(Protocol):
    def upsert(self, collection: str, items: list[VectorItem]) -> None: ...
    def delete(self, collection: str, ids: list[str]) -> None: ...
    def search(self, collection: str, vector: np.ndarray, limit: int,
               filters: Filters) -> list[Hit]: ...
    def swap(self, collection: str, new_version: str) -> None: ...
    def stats(self) -> dict: ...
```
- `memory` (default): float32 numpy matrix + metadata arrays; exact cosine; filters applied as boolean masks; persisted as `.npy` + `meta.json` in the snapshot. Enough for tens of thousands of vectors.
- `qdrant`: collections `faq_variants` and `passages`, payload indexes on `domain`, `audience`, `status`; version swap via collection aliases. Runs as a compose service under profile `vector` (section 11), so it does not run unless enabled.
- BM25 indexes stay local in both modes (keeps the hybrid logic identical).
- A contract test suite runs the same cases against both backends.
- When to turn on: > ~50k vectors, multiple service instances that must share an index, or memory pressure.

### 10.3 LLM orchestrator — `LLM_ENABLED=false` (default)

```python
class LLMProvider(Protocol):
    name: str
    def generate(self, messages: list[Message], *, json_schema: dict,
                 max_tokens: int, temperature: float, timeout_s: float) -> ProviderResult: ...

ProviderResult: text, parsed (dict | None), stop_reason, input_tokens, output_tokens, took_ms
```
- **Router**: `LLM_PROVIDERS` is an ordered chain, e.g. `ollama:qwen2.5:7b-instruct,openai_compat:local-vllm`. First valid result wins. A provider is skipped after `LLM_BREAKER_FAILURES` consecutive failures for `LLM_BREAKER_COOLDOWN_S` (circuit breaker). Per-provider timeout; total deadline `LLM_DEADLINE_S`.
- **Providers built now**: `fake` (tests) and `ollama` (local). `openai_compat` covers vLLM, LM Studio and hosted OpenAI-compatible APIs. Other providers are added as new adapter files only — no changes elsewhere. Any hosted provider (including Anthropic) needs an explicit decision first and must be listed in `LLM_ALLOWED_PROVIDERS`; the router refuses providers not on that list.
- **Prompt** (`prompt.py`): system rules — answer only from the given passages, in the requested language, short steps, no amounts/dates/promises not present in the passages, otherwise `answerable: false`. Passages are delimited and labelled by id; passage text is treated as data, not instructions.
- **Output** must match the schema `{answerable: bool, text: str, source_ids: [int]}` (use the provider's JSON/structured-output mode where available, temperature 0).

### 10.4 Answer validation (applies to every provider)
Reject (→ try next provider, finally `answerable: false`) when:
- JSON does not parse or does not match the schema;
- `source_ids` is empty or not a subset of the given passage ids;
- `text` exceeds `max_chars`, or is empty while `answerable` is true;
- `text` contains a number (amount, %, days, codes) that appears in none of the cited passages;
- the stop reason is not a normal end of turn.

### 10.5 Before turning the LLM on (decision checklist, not built now)
- Capacity: a 7B model on this CPU server takes seconds per answer and uses several cores — likely needs a separate GPU instance or a hosted provider. Re-measure before enabling.
- Eval: add a generation eval (faithfulness against passages, language correctness, refusal on unanswerable) to the harness.
- Laravel: add `HttpAnswerGenerator` (driver class) and keep its daily caps (`AnswerCallLimiter`) on.

---

## 11. Deployment (AWS `ap-south-1`, existing MaddoxPay server)

### 11.1 Pre-flight (run once on the server)
```bash
nproc; uptime; free -h; df -h /; cat /etc/os-release; docker --version
```
Also check 2 weeks of CloudWatch `CPUUtilization` (average and peak). Proceed on this server if average CPU < ~50% and ≥ 4 cores; otherwise reduce limits / use the small model, and revisit a separate instance. Need ≥ 10 GB free disk for images, models and index.

### 11.2 Dockerfile (outline)
```dockerfile
FROM python:3.12-slim AS base
RUN apt-get update && apt-get install -y --no-install-recommends \
      tesseract-ocr tesseract-ocr-hin tesseract-ocr-eng && rm -rf /var/lib/apt/lists/*
WORKDIR /srv
COPY pyproject.toml ./
RUN pip install --no-cache-dir --extra-index-url https://download.pytorch.org/whl/cpu ".[ocr]"
COPY scripts/download_models.py scripts/
RUN python scripts/download_models.py          # models baked into the image
COPY app/ app/
ENV HF_HUB_OFFLINE=1 TRANSFORMERS_OFFLINE=1 OMP_NUM_THREADS=2
USER 10001
CMD ["uvicorn", "app.main:app", "--host", "0.0.0.0", "--port", "8001", "--workers", "1"]
```

### 11.3 docker-compose.yml (outline)
```yaml
services:
  retrieval:
    image: ghcr.io/ksubodh9/smart-ai-retrieval:${TAG}
    env_file: .env
    ports: ["127.0.0.1:8001:8001"]      # never public
    volumes: ["retrieval-data:/data"]
    mem_limit: 5g
    cpus: "1.5"
    restart: unless-stopped
    healthcheck:
      test: ["CMD", "python", "-c", "import urllib.request;urllib.request.urlopen('http://127.0.0.1:8001/ready')"]
      interval: 30s
      timeout: 5s
      retries: 3
      start_period: 120s

  qdrant:                                 # VECTOR_STORE=qdrant only
    profiles: ["vector"]
    image: qdrant/qdrant:<pinned-version>
    ports: ["127.0.0.1:6333:6333"]
    volumes: ["qdrant-data:/qdrant/storage"]
    mem_limit: 1g

  ollama:                                 # LLM_ENABLED=true only; see 10.5 before using
    profiles: ["llm"]
    image: ollama/ollama:<pinned-version>
    ports: ["127.0.0.1:11434:11434"]
    volumes: ["ollama-data:/root/.ollama"]

volumes: { retrieval-data: {}, qdrant-data: {}, ollama-data: {} }
```

### 11.4 Release flow
1. Tag a release → GitHub Actions runs tests, builds the image, pushes to GHCR (private).
2. On the server, in a quiet window: `TAG=v0.x.y docker compose pull && docker compose up -d`.
3. Wait for `/ready`; Laravel fails open meanwhile.
4. Rollback: previous `TAG`, same two commands. The index volume is versioned and backward-compatible within a major version.

Building on the production server is possible but uses its CPU; prefer CI.

### 11.5 Operations
- Logs: JSON to stdout, Docker `json-file` with rotation (`max-size: 10m`, `max-file: 5`).
- Backups: not required — the index can always be rebuilt from Laravel (`smart-ai:reindex`). Keep the last 2 index versions on the volume.
- Disk hygiene: `docker image prune` after releases.

---

## 12. Configuration (env)

| Variable | Default | Meaning |
|---|---|---|
| `SERVICE_TOKEN` | — (required) | Bearer token Laravel sends |
| `DATA_DIR` | `/data` | Index snapshots |
| `EMBEDDING_MODEL` | `BAAI/bge-m3` | Dense model |
| `RERANK_ENABLED` | `true` | Cross-encoder on/off |
| `RERANK_MODEL` | `BAAI/bge-reranker-v2-m3` | |
| `RERANK_CANDIDATES` | `20` | |
| `RETRIEVER_TOP_N` | `30` | Per retriever |
| `INFERENCE_THREADS` | `2` | Thread pool size |
| `VECTOR_STORE` | `memory` | `memory` or `qdrant` |
| `QDRANT_URL` | `http://qdrant:6333` | Used only with `qdrant` |
| `TRANSLITERATION` | `off` | `off` or an implementation name (M4) |
| `SYNONYMS_FILE` | — | Optional JSON `word → [variants]` |
| `MAX_TEXT_CHARS` | `1000` | |
| `MAX_UPLOAD_MB` | `20` | |
| `ALLOW_DEBUG` | `false` | Enables `debug` in search responses |
| `LLM_ENABLED` | `false` | Master switch |
| `LLM_PROVIDERS` | `ollama:qwen2.5:7b-instruct` | Ordered chain |
| `LLM_ALLOWED_PROVIDERS` | `fake,ollama,openai_compat` | Router refuses others |
| `LLM_DEADLINE_S` | `20` | Total time per answer |
| `LLM_BREAKER_FAILURES` / `LLM_BREAKER_COOLDOWN_S` | `3` / `120` | Circuit breaker |
| `OLLAMA_URL` | `http://ollama:11434` | |
| `OPENAI_COMPAT_URL` / `OPENAI_COMPAT_KEY` | — | |

Thresholds are **not** env vars; they come from calibration and live in the index snapshot (overridable via `/v1/info`-visible config file for emergencies).

---

## 13. Laravel side (done in the package repo, listed for coordination)

- `HttpKnowledgeSource` — implements `KnowledgeSource`; calls `/v1/search` with `kinds: ["faq"]`, maps result ids to `smart_ai_error_definitions` rows, returns `KnowledgeEntry` objects (`matchType: "semantic"`, `score` from the service). Placed **first** in `knowledge.sources`; PHP text/keyword sources stay after it as fallback.
- `HttpPassageSource` — implements `PassageSource`; `kinds: ["passage"]`, passes `audiences`, loads chunk rows by id.
- `HttpAnswerGenerator` — later, as the `ai.driver` class, calling `/v1/answer`.
- Config block `retrieval`: `enabled` (env flag), `url` (`http://127.0.0.1:8001`), `token`, `timeout` (1.5 s), `connect_timeout` (0.5 s).
- Fail open on timeout, 5xx, 503 or invalid JSON: return no result and `report()` once per minute at most.
- Sync: `seed-kb` and `ingest` push to `/v1/index/*` after commit; new command `smart-ai:reindex` sends a full snapshot. `ingest` calls `/v1/documents/extract` when retrieval is enabled, the PHP extractors otherwise.
- The `Redactor` runs on the text before every call. `smart-ai:eval` keeps working and can compare PHP vs service on the same CSV.
- Package tests use `Http::fake()`; no Python needed in package CI.

---

## 14. Security and privacy

- Bound to `127.0.0.1` only; no public port, no security-group rule. Token required anyway (defence in depth); compare with `hmac.compare_digest`.
- Input is already redacted by Laravel. The service **never logs query text or document content** — logs carry a request id, text length, a salted hash, result ids, scores, decision and timings.
- `debug` output only when `ALLOW_DEBUG=true` (never in production).
- Uploaded files are processed in memory/temp and deleted; never persisted.
- Container runs as a non-root user; models are read-only; no outbound network needed at runtime (`HF_HUB_OFFLINE=1`). With `LLM_ENABLED` and a hosted provider, outbound access is limited to that provider and only redacted text plus passages are sent.
- All data stays in `ap-south-1`.
- Dependencies pinned with hashes; `pip-audit` in CI.

---

## 15. Observability

- Structured JSON logs per request (see 14).
- `/v1/info` for versions and switches.
- Optional `/metrics` (Prometheus format): request counts by decision, latency histograms, index size, reranker time. Off unless `METRICS_ENABLED=true`.
- Weekly review loop (with Laravel): unresolved conversations → new variants/entries → reindex → eval run.

---

## 16. Testing

- Unit: normalisation (Devanagari, nukta, error codes), tokenisation, char n-grams, RRF, thresholds, chunker (port the PHP `TextChunker` test cases so behaviour matches: never cross a heading, split long paragraphs at sentences incl. `।`, then words, then mid-word).
- Store contract tests: identical cases for `memory` and `qdrant` (qdrant tests run only when a Qdrant URL is set).
- LLM: router and validation tests with the `fake` provider (timeouts, invalid JSON, invented numbers, foreign source ids, breaker). No real LLM in CI.
- API tests with a tiny stub embedding model (deterministic vectors) so CI does not download real models.
- Eval run on `dev` in CI as an informational job (fails only on crash); `test` split reported at milestone ends.

---

## 17. Milestones

Effort estimates assume one developer; they are rough.

| # | Milestone | Deliverables | Done when |
|---|---|---|---|
| M0 | Skeleton (1 d) | Repo, pyproject, config, auth, `/health` `/ready` `/v1/info`, logging, CI, Dockerfile | Container starts locally; CI green |
| M1 | Eval + BM25 baseline (2 d) | `eval/` data import, splits, metrics, reports; BM25 word + char retrievers; in-process search | First report vs the 4.4% baseline, per tag |
| M2 | Dense + hybrid (2 d) | Embedding model, `VectorStore` protocol + `memory` backend, RRF, ablation table, model comparison (bge-m3 vs e5-small) | Hybrid beats best single retriever on dev recall@5 |
| M3 | Rerank + decision (2 d) | Reranker, calibrated thresholds, `decision`/`band`, latency measured with container limits | Dev precision of answered ≥ 0.90 at the chosen threshold; p95 ≤ 800 ms; **test report** |
| M4 | Hinglish & variants (2–3 d + team time) | Variant workflow (`variants.csv`), synonyms file, transliteration experiment behind `TRANSLITERATION` | Hinglish-tagged recall@5 measured before/after; keep only what improves dev |
| M5 | API + sync + deploy (3 d) | `/v1/search` final, `/v1/index/*` with atomic swap + persistence, snapshot load at startup, GHCR release, compose on server; Laravel `HttpKnowledgeSource` + `reindex` behind flag | On the server, Laravel answers FAQ queries via the service; turning the service off falls back cleanly |
| M6 | Documents (3–4 d) | Extractors, OCR, chunker port, `/v1/documents/extract`, passage indexing/search with audience filter; Laravel `HttpPassageSource` | Ingest a real PDF (text + scanned) end to end; passage queries in eval |
| M7 | Switches ready (2–3 d) | `qdrant` backend + contract tests + compose profile; `llm/` package: protocol, router, breaker, prompt, validation, `fake` + `ollama` + `openai_compat` adapters, `/v1/answer` (503 when off) | Both switches work in a local compose run; default image and production config unchanged (both off) |

Initial targets (revisit after M1): dev recall@5 ≥ 0.85, precision of answered ≥ 0.90, correct abstention ≥ 0.80, p95 ≤ 800 ms on the server.

---

## 18. Risks and mitigations

| Risk | Mitigation |
|---|---|
| CPU contention with production | Container `cpus`/`mem_limit`, one worker, heavy indexing/OCR off-peak, `RERANK_ENABLED=false` / small model as fallbacks |
| Hinglish quality stays low | Variants from real conversations first; transliteration only if eval shows gain |
| Overfitting to 158 queries | Fixed dev/test split; test reported only at milestone ends; grow the set from widget logs |
| KB coverage gaps (wallet top-up, failed recharge/DMT/bill refunds, subscriptions, onboarding steps, profile changes) | Separate content work by the team; misses classified as "retrieval miss" vs "no entry" in every report |
| Wrong figures in KB answers (commissions, charges, menu paths) | Team verifies every number/path before launch; time-sensitive entries get a review date |
| Service down or slow | Laravel fails open to PHP sources/escalation; healthcheck + restart policy |
| Disk fills (images + models) | Pre-flight check, image prune after releases, keep 2 index versions |
| LLM switched on without capacity | Section 10.5 checklist is mandatory before `LLM_ENABLED=true` in production |

---

## 19. Open items before / during M0

1. Server pre-flight results (cores, CloudWatch CPU, free disk, OS) → confirm limits and default model size.
2. Final `kb_eval.csv` with `expected` ids and tags; who labels `none` vs `data_tool`.
3. Who writes the Hinglish/Hindi variants and verifies KB figures (support team owner).
4. GHCR (free, private) vs ECR for images.
5. Synonym list to start from (copy the host's `knowledge.synonyms`).
