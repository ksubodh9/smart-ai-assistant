# Smart AI Assistant - Architecture Overview

## 🏗️ System Architecture

```
┌─────────────────────────────────────────────────────────────────┐
│                        USER INTERFACE                            │
│                     (widget.blade.php)                           │
│                                                                   │
│  ┌──────────────┐  ┌──────────────┐  ┌──────────────┐          │
│  │   Welcome    │  │ Error Tags   │  │ Chat Input   │          │
│  │   Message    │  │  Container   │  │     Bar      │          │
│  └──────────────┘  └──────────────┘  └──────────────┘          │
│                                                                   │
│  ┌──────────────────────────────────────────────────┐           │
│  │          Chat Messages Container                  │           │
│  │  ┌────────────┐  ┌────────────┐                  │           │
│  │  │   User     │  │ Assistant  │                  │           │
│  │  │  Message   │  │  Message   │                  │           │
│  │  └────────────┘  └────────────┘                  │           │
│  └──────────────────────────────────────────────────┘           │
└─────────────────────────────────────────────────────────────────┘
                              │
                              ▼
┌─────────────────────────────────────────────────────────────────┐
│                    JAVASCRIPT LAYER                              │
│                                                                   │
│  ┌──────────────────────────────────────────────────────────┐   │
│  │              assistant.js (Main Controller)               │   │
│  │                                                            │   │
│  │  • Coordinates all managers                               │   │
│  │  • Handles error scanning                                 │   │
│  │  • Manages message sending                                │   │
│  └──────────────────────────────────────────────────────────┘   │
│                              │                                    │
│         ┌────────────────────┼────────────────────┐             │
│         ▼                    ▼                    ▼             │
│  ┌─────────────┐    ┌─────────────┐    ┌─────────────┐        │
│  │ ui-manager  │    │ api-manager │    │file-preview │        │
│  │    .js      │    │    .js      │    │    .js      │        │
│  │             │    │             │    │             │        │
│  │ • Error     │    │ • Error     │    │ • Thumbnail │        │
│  │   tags      │    │   queries   │    │   preview   │        │
│  │ • Chat      │    │ • Chat      │    │ • Fullscreen│        │
│  │   messages  │    │   messages  │    │   modal     │        │
│  │ • Panel     │    │ • User data │    │ • File      │        │
│  │   state     │    │             │    │   handling  │        │
│  └─────────────┘    └─────────────┘    └─────────────┘        │
│         │                    │                    │             │
└─────────┼────────────────────┼────────────────────┼─────────────┘
          │                    │                    │
          ▼                    ▼                    ▼
┌─────────────────────────────────────────────────────────────────┐
│                      BACKEND API                                 │
│                                                                   │
│  ┌──────────────────────────┐  ┌──────────────────────────┐    │
│  │  /smart-assistant/help   │  │ /customer-support/raise  │    │
│  │                          │  │        /ticket           │    │
│  │  • Receives error text   │  │                          │    │
│  │  • Queries knowledge base│  │  • Creates support ticket│    │
│  │  • Returns EN/HI answers │  │  • Handles file uploads  │    │
│  └──────────────────────────┘  └──────────────────────────┘    │
└─────────────────────────────────────────────────────────────────┘
```

## 🔄 User Flow Diagrams

### Flow 1: Panel Opens → Error Detection

```
User clicks toggle button
         │
         ▼
Panel opens with animation
         │
         ▼
Show welcome message
"Hello! I'm Soniya..."
         │
         ▼
Status: "Scanning your page..."
         │
         ▼
Scan DOM for error selectors
(.alert-danger, .invalid-feedback, etc.)
         │
         ├─── No errors found ───────────┐
         │                                │
         ▼                                ▼
    Errors found                  Status: "No errors detected"
         │                                │
         ▼                                ▼
Display error tags              Show chat input bar
as clickable chips                      │
         │                               │
         └───────────────┬───────────────┘
                         │
                         ▼
                   User can chat
```

### Flow 2: Error Tag Clicked

```
User clicks error tag
         │
         ▼
Highlight tag as selected
(⚠️ changes to ✓)
         │
         ▼
Hide welcome message
         │
         ▼
Show chat input bar
         │
         ▼
Add user message to chat
"Help me with: [error text]"
         │
         ▼
Show typing indicator
(animated dots)
         │
         ▼
Send error to API
POST /smart-assistant/help
         │
         ├─── Success ──────┬─── Error ───┐
         │                  │              │
         ▼                  ▼              ▼
Hide typing          Network error   Parse error
indicator                 │              │
         │                ▼              ▼
         ▼          Show network    Show parse
Display AI          error msg      error msg
response in
chat bubble
(EN + HI)
```

### Flow 3: File Attachment

```
User clicks attachment icon
         │
         ▼
File picker opens
         │
         ▼
User selects file
         │
         ▼
Determine file type
(image/pdf/other)
         │
         ├─── Image ────┬─── PDF ────┬─── Other ───┐
         │              │             │             │
         ▼              ▼             ▼             ▼
Show image      Show PDF icon  Show file icon  Show file icon
thumbnail                                              │
         │              │             │               │
         └──────────────┴─────────────┴───────────────┘
                        │
                        ▼
         Display preview with:
         • Thumbnail
         • Filename
         • File size
         • Remove button
                        │
         ┌──────────────┴──────────────┐
         │                             │
         ▼                             ▼
Click thumbnail              Click remove button
         │                             │
         ▼                             ▼
Open fullscreen modal        Clear preview
with dark overlay            Reset file input
         │
         ▼
Show full size image/PDF
         │
         ▼
Close with:
• × button
• Overlay click
• ESC key
```

### Flow 4: Send Message

```
User types message
(with optional file)
         │
         ▼
User clicks send button
or presses Enter
         │
         ▼
Validate input
(message or file required)
         │
         ├─── Invalid ───┐
         │                │
         ▼                ▼
    Valid input      Do nothing
         │
         ▼
Disable send button
         │
         ▼
Add user message to chat
         │
         ▼
Clear input & file preview
         │
         ▼
Show typing indicator
         │
         ▼
Create FormData with:
• User info (maddox_id, name, phone)
• Message text
• Error context (if any)
• File (if attached)
         │
         ▼
POST /customer-support/raise/ticket
         │
         ├─── Success ──────┬─── Auth Error ──┬─── Network Error ──┐
         │                  │                  │                    │
         ▼                  ▼                  ▼                    ▼
Hide typing          Show auth msg      Show network msg    Show error msg
indicator                 │                   │                   │
         │                │                   │                   │
         ▼                │                   │                   │
Show success msg          │                   │                   │
in chat bubble            │                   │                   │
         │                │                   │                   │
         └────────────────┴───────────────────┴───────────────────┘
                                      │
                                      ▼
                              Re-enable send button
```

## 📊 Data Flow

### Error Query Data Flow

```
┌──────────┐     error_text      ┌──────────┐     Query KB     ┌──────────┐
│          │  ─────────────────▶ │          │ ───────────────▶ │          │
│  Client  │     page_url        │  Backend │                  │ Database │
│          │                     │   API    │                  │   (KB)   │
│          │  ◀─────────────────  │          │ ◀───────────────  │          │
└──────────┘   answer_en/hi      └──────────┘   Match result   └──────────┘
               source (known/
                unknown)
```

### Chat Message Data Flow

```
┌──────────┐    FormData:         ┌──────────┐   Create ticket  ┌──────────┐
│          │  • maddox_id         │          │  ───────────────▶│          │
│  Client  │  • name              │  Backend │                  │ Database │
│          │  • phone             │   API    │                  │ (Tickets)│
│          │  • description       │          │                  │          │
│          │  • attachment        │          │                  │          │
│          │  ─────────────────▶  │          │                  │          │
│          │                      │          │                  │          │
│          │  ◀─────────────────  │          │ ◀───────────────  │          │
└──────────┘   success/error      └──────────┘   Ticket created └──────────┘
               message
```

## 🎨 Component Hierarchy

```
SmartAssistant (Main Controller)
│
├── UIManager
│   ├── togglePanel()
│   ├── showWelcomeMessage()
│   ├── renderErrorTags()
│   ├── handleErrorTagClick()
│   ├── addChatMessage()
│   ├── showTypingIndicator()
│   └── scrollChatToBottom()
│
├── APIManager
│   ├── sendErrorQuery()
│   ├── sendChatMessage()
│   └── getUserData()
│
└── FilePreviewManager
    ├── handleFileSelect()
    ├── showPreview()
    ├── getThumbnailContent()
    ├── openFullscreen()
    └── removeFile()
```

## ⚙️ Backend Resolution Pipeline

`POST /smart-assistant/message` (typed text, picked page errors, suggestions)
and the older `POST /smart-assistant/help` (page errors only) are thin
controllers that hand the work to `Http\MessageResponder` and from there to
small, replaceable classes. The flow is the same for every host; what differs
between hosts is configuration. Neither endpoint creates a ticket.

```
validate (max 1000 chars, page path only)
  → UserContextResolver        who is the user (host decides)
  → ConversationStore::open    continue the sent conversation_id if it is the caller's
                               and not idle; otherwise start a new one
  → Interpreter                text → StructuredProblem (intent, domains, signals)
  → ResolverPipeline
       strategies, in config order, first non-null wins:
         InputGuardStrategy          greeting / vague / noise / abuse → canned reply
         ExplicitEscalationStrategy  "talk to a human"     (capability: escalation)
         DataToolStrategy            host DataTool for an entity in the message, after
                                     authorize() (capability: data_tools)
         KnowledgeLookupStrategy     KnowledgeSource match (capability: knowledge)
         FallbackStrategy            "not documented" + raise-ticket hint
       guards, applied to the winner:
         ClarifyOnceGuard            same canned reply twice → exit
         LoopGuard                   same answer twice → exit
  → ConversationStore::record  only if Resolution::persist; user text redacted;
                               status resolved / unresolved
  → ResponseSerializer         protocol 1: {protocol, conversation_id, blocks, actions, meta}
                               + legacy {source, answer_en, answer_hi, input_type, category?}
```

| Piece | Where | Replace via |
|---|---|---|
| Contracts and data objects | `src/Core/Contracts`, `src/Core/Data` | — |
| `ResolverPipeline` | `src/Core/Resolution` | — |
| Strategies | `src/Strategies` | `resolution.strategies` (add host classes) |
| Guards | `src/Resolution/Guards` | `resolution.guards` |
| `RuleBasedInterpreter` + `InputClassifier` | `src/Understanding`, `src/Support` | `understanding.patterns`, `understanding.categories` |
| `DatabaseKnowledgeSource` | `src/Knowledge` | `default_service` (the domain searched) |
| Reply texts | `Support\ResponseCatalog::DEFAULTS` | `responses` (per key) |
| Identity | `Support\LaravelAuthUserContextResolver` | `user_resolver` |
| Redaction | `Support\DefaultRedactor` | `redactor` |
| Conversations | `Persistence\EloquentConversationStore` | `conversations.idle_minutes`, `conversations.retention_days` |
| Data tools | host classes (`Core\Contracts\DataTool`) | `data_tools`, `understanding.entities`, `capabilities.data_tools` |
| Knowledge sources | `Knowledge\CompositeKnowledgeSource` over `DatabaseKnowledgeSource` (exact text) then `KeywordKnowledgeSource` (all words, any order) | `knowledge.sources`, `knowledge.synonyms`, `seed-kb --keywords` |

**Data tools.** The package has no access to host tables. A host exposes one
piece of data through a `DataTool`: the interpreter extracts entities with the
host's regexes (`understanding.entities`), and the first tool whose
`argumentSchema()` is fully covered runs for the logged-in user:

```
entities found? ─no→ next strategy
  → tool.authorize(user, args) ─false→ "couldn't find that reference in your account"
  → tool.execute(user, args)  → ToolResult (masked label/value pairs)
  → key_value block + plain-text answer; audit log: tool, user id, outcome
```

"Not yours" and "does not exist" get the same reply, so nobody can find out
whether a reference exists. Execute never runs without authorize. This is the
same authorize path a future AI component would have to use.

**Conversations.** One chat is one row in `smart_ai_conversations`. The
widget keeps the id it gets back in `sessionStorage` and sends it with the next
message (and with a support request). The id is only a hint: it is honoured for
the same user id, or for guests the same session (a sha256 of the session id in
`meta.guest_key`), and only within `idle_minutes`. Otherwise a new conversation
starts, so a guessed id never reaches someone else's conversation.

Guard state (last reply sent) lives in the conversation's `meta.state` through
the `ConversationState` contract. Canned replies store no text; KB answers and
fallbacks add a user and an AI message. Status: `open` → `resolved` /
`unresolved` (latest stored outcome) → `escalated` once a ticket is created
(final). `php artisan smart-ai:prune` deletes conversations idle longer than
`retention_days`; hosts schedule it.

**Reply language.** `Support\Locales` (config `locales`) chooses one language
per reply: the `locale` the widget sends (its language menu; `auto` skips
this), else the language the message is written in
(`StructuredProblem::$signals['language']`: by script, by host word patterns,
or the catch-all language for 3+ words), else the language used earlier in the
conversation (`meta.state`), else `UserContext::$locale`, else the default.
Strategies return every translation they have (`Resolution::$answers`, code =>
text); the serializer and the store pick one, following each language's
`fallback` and then the default.

**Wire format (protocol 1).** `blocks` holds one `text` block in the reply
language (its `locale` names the language actually shown, which differs when a
translation is missing), with `format: "basic"` (`**bold**` and line breaks;
rendered as text). `meta.locale` is the reply language.
`actions` offers `escalate` after unresolved replies, requests for a human and
exits. The legacy fields stay
for one release; `SmartAssistant.renderResponse()` prefers blocks.

### Status notices (`status_notices` capability)

Known issues per service, in `smart_ai_status_notices` (`service` = a category
tag, `messages` = text per language, `starts_at`, `ends_at`, `posted_by`).
`Notices\StatusNoticeManager` posts and ends them (used by `smart-ai:notice`);
ending sets `ends_at`, so rows stay as history. A notice without an end time
ends after `status_notices.default_minutes`.

`Core\Contracts\StatusNoticeSource` (default `Notices\DatabaseStatusNoticeSource`)
returns the active ones. They are used in two places:
- `GET /smart-assistant/notices` (`NoticeController`): shown above the welcome
  text each time the panel opens (`ResponseCatalog` key `status_notice`).
- `Strategies\StatusNoticeStrategy`, first in `resolution.strategies`: for
  `report_error`, `vague` and `request_human` messages whose domain matches a
  notice's service (case-insensitive), it replies with the notice
  (`status_notice_reply`), outcome `notice`, stored with `data.notices`. The
  shown ids go to `meta.state`, so each notice is shown once per conversation
  and later messages reach the other strategies. The conversation status is
  not changed. After a request for a human the reply keeps the escalate action.

`NoticeFormatter` builds one paragraph per notice and language; a notice with
no text in a language uses the default language's text.

### FAQ search (`faq_search` capability)

`Strategies\FaqSearchStrategy`, after the playbooks and before the input guard:
the redacted message goes to `Core\Contracts\FaqSearch` (default
`Faq\HttpFaqSearch`, over `Faq\RetrievalClient`), which returns a decision and
entry ids. `answer` gives the stored answer of the first id, `ambiguous` a choice
of buttons (outcome `choose`), anything else null. If the first id no longer
exists the answer is dropped, not replaced by the second. A `request_human`
message only gets `answer`, and keeps the escalate action; a `vague` one only gets
the choice, even for `answer`. Greetings, noise and
abuse are never sent.

FAQ entries are rows of `smart_ai_error_definitions` with `meta.match = faq`
(`Faq\FaqRepository`): `key_text` is the question, `meta.variants` the other
phrasings, `meta.label` the button texts, `meta.key` the fixed name in the
answers sheet, `meta.answers` the languages without a column, `meta.outdated` the
translations that no longer fit the English text. `ErrorDefinition::answers()`
returns what users may see. `Faq\FaqSheet` reads and writes the sheet,
`Faq\FaqSheetChecker` compares it with the stored entries without changing
anything; the import runs the check first. `smart-ai:reindex` sends question and
phrasings, never answers. `HttpFaqSearch` fails open and pauses for
`retrieval.retry_after` seconds (cache) after a failure, reporting it once.

Before the search, `FaqRepository::contained()` looks for an entry whose question
or phrasing stands word for word in the message (longest wins; one shared by two
entries does not decide). Errors clicked on the page need a phrasing of 2+ words,
typed text 3+, or a phrasing that is the whole message. So add the exact error
texts as phrasings.

`Http\PickResponder` answers picked buttons for `/record` and `/faq`.

### Playbooks (`playbooks` capability)

Status replies from the user's own records. `Playbooks\PlaybookRegistry` builds
each config entry into a `Playbook`, with a host `Core\Contracts\RecordSource`
(or `SampleRecordSource`: config `samples`, marked, never in production).
`Playbooks\PlaybookResponder` is the only place that words a reply: the record's
status picks text and outcome, `:detail` comes from the record and `{{key}}` from
the facts, and a line with an unknown value is dropped. A status without a rule
gets `record_unknown` and a ticket button.

- `Strategies\PlaybookStrategy`, after the status notice and before the input
  guard: `report_error` messages in the playbook's category that match one of its
  patterns, and `vague` ones when there are open records. One record: its status.
  Several: outcome `choose` with one button each (max 3). None, a typed reference
  (entities) or a failing source: null, the next strategy runs.
- `RecordController`: `GET /open-items` (open records when the widget opens;
  stores nothing) and `POST /record` (a picked record; same reply format as
  `/message`, guards do not run). Ids come from the browser, so `find()` checks
  ownership; "not yours" and "does not exist" give the same `tool_not_found`.
- Outcome `pending` sets the conversation status `pending`. `LoopGuard` skips
  playbook replies: asking for a status again is not a loop.
- `Resolution::$actions` carries the buttons (`record`, `other`, `escalate` with
  playbook + record). `/escalate` re-reads the record and passes its facts on.

### Facts (`{{key}}` in answers)

Values that change over time, in `smart_ai_facts` (`key`, `texts` per language,
`starts_at`, `set_by`). Rows are only added: the current value is the newest
one that has started, and a row with null `texts` withdraws the fact.
`Facts\FactManager` is the write side (used by `smart-ai:fact`).

`KnowledgeLookupStrategy` passes each answer through `Facts\FactRenderer`, which
reads `Core\Contracts\FactSource` (default `Facts\DatabaseFactSource`) only when
the answer has placeholders. A line with a missing fact is dropped; if nothing
is left the strategy returns null and the next one runs. The stored message is
the rendered text, i.e. what the user saw.

### Evaluation (`smart-ai:eval`)

`Evaluation\Evaluator` replays queries through the bound `Interpreter` and
`ResolverPipeline`, each with a fresh `InMemoryConversationState` and a guest
`UserContext`, without the `ConversationStore`. It counts outcomes, sources,
categories and entities, scores optional labels, and groups the texts of one
outcome (normalized and redacted). `Evaluator::summary()` gives the percentages
saved with `--json` and compared with `--baseline`, so every change to rules,
knowledge or tools has a before/after number.

### Documents (`smart-ai:ingest`)

Host documents are a second kind of knowledge, kept apart from the KB table
because passages are not answers. `Documents\DocumentIngester` picks a
`Core\Contracts\TextExtractor` by file extension (`DEFAULT_EXTRACTORS`, merged
with `documents.extractors`), and `Documents\TextChunker` splits the text into
passages. Extractors write headings as Markdown heading lines, so passages
never cross a heading and carry the heading path. A sha256 checksum makes
re-ingesting the same file a no-op. A changed file under the same domain and
title becomes version n+1, and the previous active version is archived in
the same transaction. Extraction runs before the transaction, so a failed
file leaves the current version active.

Tables: `smart_ai_documents` (one row per version: `service`, `title`,
`file_name`, `mime`, `size`, `checksum`, `audience` public/users, `version`,
`status` active/archived) and `smart_ai_document_chunks` (`position`,
`heading`, `content`, FULLTEXT on heading + content on MySQL/MariaDB).

### Document answers (`document_answers` capability)

**Retrieval.** `Core\Contracts\PassageSource` (default
`Knowledge\DocumentKnowledgeSource`) returns `Core\Data\Passage` objects.
It is kept apart from `KnowledgeSource` on purpose: a passage is material an
answer is grounded in, not an answer the user sees as written. The message
is reduced to search words (no stopwords from
`DEFAULT_STOPWORDS` + `documents.retrieval.stopwords`, no Latin words under
3 letters). MySQL/MariaDB narrow the candidates with `MATCH … AGAINST`. When
that finds nothing (InnoDB splits Devanagari words at vowel signs), and on
other databases, a LIKE search is used. Each candidate is scored in PHP as the
share of search words it contains (plural "s" tolerated), so
`documents.retrieval.min_score` is a plain fraction on every database.
Domain, `status = active` and the allowed audiences are filtered in SQL.

**Answering.** `Strategies\DocumentAnswerStrategy` runs after
`KnowledgeLookupStrategy` for `report_error` messages. Guests are skipped
unless `documents.answers.guests` is on, and then they only search `public`
documents. Then:
1. Search for passages. If there are none, return null: no LLM call.
2. `Answering\AnswerCallLimiter` checks the daily caps (overall and per
   user). This uses the cache.
3. `Core\Contracts\AnswerGenerator` (`ai.driver`) gets the **redacted**
   question, the passages and the reply language ("Hindi (hi)").
4. An answer comes back with `answerable` and some text. It becomes an
   `answered` resolution with source `document`, plus a
   `responses.document_sources` line naming the documents used. It is
   stored with `data.documents` (id, title, version) and `data.passages`.

Anything else (unanswerable, null, an exception, which goes to `report()`)
returns null, so the fallback replies as before.

`Answering\AnthropicAnswerGenerator` is the `anthropic` driver. It uses the
optional official SDK (`anthropic-ai/sdk`) and makes one beta Messages call
with a JSON-schema `outputConfig` (`{answerable, answer, source_ids}`),
`effort` from config, and the server-side `fallbacks: "default"` (beta
`server-side-fallback-2026-07-01`; `ai.fallbacks = null` turns it off). The
HTTP timeout is set on a Guzzle transporter, because the SDK leaves timeouts
to the HTTP client. Anything other than `stop_reason = end_turn` (a refusal,
or a cut-off at `max_tokens`) and malformed JSON give null. The passages and
the question are wrapped in tags they cannot close. `NullAnswerGenerator`
(driver `null` or any unknown value, such as the old `openai` stub) never
answers.

`smart-ai:eval` forces the capability off, so evaluation never calls the LLM.
When active documents exist, it counts the queries that have a passage above
`min_score` (`with_passages`, and `unresolved_with_passages`: the ones
document answers would take over for a logged-in user).

InnoDB FULLTEXT indexes only see committed rows, so `DocumentKnowledgeSourceTest`
uses `DatabaseTruncation` (and empties the document tables in `tearDown`)
instead of `RefreshDatabase`.

### Widget configuration (`widget`)

The view is the same for every host; `Support\WidgetConfig` turns
`config('smart-ai-assistant.widget')` into what it renders:

```
widget.branding   → escaped texts in the HTML; hex colours → CSS variables
widget.features   → which buttons/scripts are rendered (attachments, screenshot,
                    html2canvas, host-compat.js) + sa-config for the scripts
widget.suggestions→ starter buttons (only with resolve_typed_messages)
widget.page_scan  → sa-config → UIManager.collectPageErrors()
```

`host-compat.js` holds the Bootstrap modal focus fixes and the input
re-enable observers, only for hosts that need them. Pages rendered by an older
published view send no `widget` config; for them `UIManager` falls back to the
old built-in scan rules and loads `host-compat.js` itself, so upgrading the
package before deleting a customised view changes nothing.

### Typed messages (`features.resolve_typed_messages`)

```
flag off (old flow)                    flag on
───────────────────                    ───────
typed text                             typed text
  → JS pre-filter (junk/greeting/        → POST /message (source: typed)
    vague answered locally)              → reply rendered from blocks
  → ticket, immediately                  → if actions has "escalate":
                                             [Raise ticket] → shows what will be sent
                                             → [Send to support] → POST /escalate
                                             → [Cancel]          → nothing sent
```

Files attached to a typed message stay in the preview and only go with a
confirmed ticket; if the reply offers no ticket, the widget offers to send the
attachment. Files without text skip the assistant and go straight to the offer.
Error chips also use `/message` (source `page_error`) when the flag is on. The
widget renders only action ids it has a handler for (`escalate`), so the server
cannot make it run anything else. Ticket volume and resolution rate can be
compared before and after through `smart_ai_conversations.status`.

### Escalation: `POST /smart-assistant/escalate`

Used by the widget for typed messages when `features.server_escalation` is on.
`EscalationController` follows the same shape as `/help`:

```
UserContextResolver            guests get 401; identity fields in the form are ignored
  → validate                   message or attachments; limits from config('escalation')
  → Interpreter                only for domain tags (e.g. AEPS), passed to the channel
  → ConversationStore::open    same rule as /help
  → EscalationChannel          host system decides: created / rejected / throttled / failed
  → recordEscalation           user message (redacted) + system message with the outcome;
                               "created" marks the conversation escalated
  → JSON                       {conversation_id, status, message, reference, view_url}; 201 / 422 / 429 / 503
```

| Piece | Where | Replace via |
|---|---|---|
| `EscalationChannel` contract, `EscalationRequest` / `EscalationResult` | `src/Core` | — |
| `NullEscalationChannel` (default, rejects), `LogEscalationChannel` (dev) | `src/Escalation` | `escalation.channel` |

The widget learns the endpoint and the flag from a `<script type="application/json"
id="sa-config">` block in the view. With the flag on, the view renders no
`sa-user-*` inputs. MaddoxPay's channel (`App\SmartAssistant\MaddoxPayTicketChannel`)
uses the host's `TicketService`, which `QueryController::raiseTicket` also uses,
so both share the 10-minute limit and ticket creation.

## 🔐 Security Considerations

1. **CSRF Protection**: All API calls include CSRF token
2. **File Validation**: Client-side file type checking
3. **User Authentication**: Checks for logged-in user before sending
4. **Input Sanitization**: Backend should sanitize all inputs
5. **File Upload Limits**: Server-side file size validation

## 🚀 Performance Optimizations

1. **Lazy Loading**: Panel content loads only when opened
2. **Debouncing**: Textarea auto-expand is optimized
3. **Memory Management**: Object URLs are revoked after use
4. **Efficient DOM Updates**: Minimal reflows and repaints
5. **CSS Animations**: Hardware-accelerated transforms

---

**This architecture ensures:**
- ✅ Separation of concerns
- ✅ Easy maintenance
- ✅ Scalability
- ✅ Testability
- ✅ Performance
