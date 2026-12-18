# Smart AI Assistant v2.0

> A modern, intelligent chat assistant for Laravel applications with automatic error detection, file attachments, and bilingual support.

[![Version](https://img.shields.io/badge/version-2.0.0-blue.svg)](CHANGELOG.md)
[![Laravel](https://img.shields.io/badge/Laravel-8.x%2B-red.svg)](https://laravel.com)
[![License](https://img.shields.io/badge/license-Proprietary-green.svg)](LICENSE)

---

## 🌟 Features

- ✅ **Auto Error Detection** - Automatically scans pages for errors
- ✅ **Clickable Error Tags** - Interactive chips for found errors
- ✅ **Modern Chat UI** - WhatsApp/ChatGPT-inspired design
- ✅ **File Attachments** - Upload images, PDFs, and documents
- ✅ **Fullscreen Preview** - View attachments in fullscreen modal
- ✅ **Bilingual Support** - English and Hindi responses
- ✅ **Typing Indicators** - Animated dots while waiting
- ✅ **Smart Context** - Includes error context in queries
- ✅ **Responsive Design** - Works on mobile and desktop
- ✅ **Smooth Animations** - Professional transitions and effects

---

## 📸 Screenshots

See the visual mockups showing the modern, premium design!

---

## 🚀 Quick Start

### Installation

This package is already installed in your Laravel application.

### Deployment

```bash

# Clear caches
php artisan cache:clear
php artisan view:clear

# Publish assets
php artisan vendor:publish --tag=smart-ai-assistant-assets --force
php artisan vendor:publish --tag=smart-ai-assistant-views --force

# Hard refresh browser
# Ctrl + Shift + R
```

### Usage

Add the widget to any Blade template:

```blade
<x-smart-assistant-widget />
```

That's it! The assistant will appear as a floating button in the bottom-right corner.

---

## 📚 Documentation

| Document | Description |
|----------|-------------|
| **[UPGRADE_SUMMARY.md](UPGRADE_SUMMARY.md)** | Complete upgrade overview |
| **[DEPLOYMENT_GUIDE.md](DEPLOYMENT_GUIDE.md)** | Step-by-step deployment |
| **[README_UPGRADE.md](README_UPGRADE.md)** | Feature documentation |
| **[ARCHITECTURE.md](ARCHITECTURE.md)** | System architecture |
| **[QUICK_REFERENCE.md](QUICK_REFERENCE.md)** | Developer quick reference |
| **[CHANGELOG.md](CHANGELOG.md)** | Version history |

---

## 🎯 How It Works

### 1. Panel Opens
- Shows welcome message: "Hello! I'm Soniya"
- Automatically scans page for errors
- Displays status: "Scanning your page..."

### 2. Error Detection
- Scans for: `.alert-danger`, `.invalid-feedback`, `.text-danger`, `.smart-error`
- Displays errors as clickable tags
- Shows warning icon (⚠️)

### 3. User Interaction
- Click error tag → Sends to API → Shows AI response
- Or type manual message → Send to support
- Attach files for context

### 4. AI Response
- Replies in one language: the one picked in the header menu, or the language
  the user wrote in (`locales` config; e.g. English, Hindi, Hinglish)
- Displays in chat bubble format, with "Raise ticket" under replies it could
  not answer
- Auto-scrolls to bottom

---

## 🎨 Customization

### Branding, page scan and widget features

Everything is set in `config/smart-ai-assistant.php` under `widget`; do not
publish or edit the view. Each section replaces only the keys you list:

```php
'widget' => [
    'branding' => [
        'title'            => 'Help desk',
        'welcome_title'    => "Hello! I'm Asha",
        'welcome_subtitle' => 'How may I assist you today?',
        'footer'           => 'Powered by Example',   // null hides it
        'primary_color'    => '#0a7d5a',              // hex only
        'secondary_color'  => '#095c45',
    ],
    'features' => [
        'page_scan' => true, 'attachments' => true, 'screenshot' => true,
        'bootstrap_modal_compat' => false,  // Bootstrap modals steal the chat input's focus
    ],
    'suggestions' => ['Money deducted but transaction failed'],  // needs resolve_typed_messages
    'page_scan' => [
        'ids'             => ['payment-error'],       // always errors
        'selectors'       => ['.alert-danger'],        // always errors
        'soft_selectors'  => ['.text-danger'],         // errors unless an ignore rule applies
        'ignore_classes'  => ['invalid-feedback'],
        'ignore_ids'      => ['status'],
        'ignore_patterns' => ['^(loading\.*|please\s+wait)$'],  // JS regex, case-insensitive
    ],
],
```

Pages can also mark an element the scan must skip with `data-sa-ignore`.

### Host configuration checklist

The package defaults are generic (English replies, no categories, knowledge
domain `general`). Publish the config once
(`php artisan vendor:publish --tag=smart-ai-assistant-config`) and set:

1. `middleware`: keep `web` and add your auth middleware.
2. `user_resolver`: only if you don't use Laravel's auth guard (e.g. Sentinel).
3. `default_service`: the knowledge domain your KB rows use
   (`smart-ai:seed-kb file.xlsx --domain=...`).
4. `understanding.patterns` / `understanding.categories`: your language and
   product vocabulary. A pattern type you list replaces its defaults.
5. `locales` and `responses`: your reply languages (label, Unicode `script`,
   word `patterns` for romanised text, `fallback`), and the reply texts to
   change, per key, with one text per language code. With more than one
   language, the widget shows a language menu (Auto + each language).
6. `resolution.strategies`: add your own `ResolutionStrategy` classes; keep
   `FallbackStrategy` last.
7. `escalation.channel`: your `EscalationChannel` class that turns a support
   request into a ticket in your system (the default rejects every request).
   Set `escalation.attachments` and `escalation.max_message_length` within
   your system's limits.
8. `features.server_escalation` (or `SMART_AI_SERVER_ESCALATION=true`): send
   typed messages through the package endpoint and your channel. While it is
   off, the widget posts to `/customer-support/raise/ticket` with identity
   fields rendered into the page.
9. `conversations.retention_days` (or `SMART_AI_RETENTION_DAYS`): how long
   to keep stored conversations, then schedule `php artisan smart-ai:prune`
   daily. `null` keeps everything.
10. `features.resolve_typed_messages` (or `SMART_AI_RESOLVE_TYPED_MESSAGES=true`):
    typed messages go to the assistant first, and a ticket is created only
    after the user presses "Raise ticket" and confirms. While it is off, every
    typed message that passes the widget's own checks becomes a ticket.
11. `widget`: branding, page scan rules and widget features (see above).
12. `data_tools`, `understanding.entities` and `capabilities.data_tools` (or
    `SMART_AI_DATA_TOOLS=true`): answers from your own data, e.g. a
    transaction's status when the message contains its reference. Implement
    `Subodh\SmartAiAssistant\Core\Contracts\DataTool`; `authorize()` must
    check that the user may see the record, and `execute()` must return masked,
    display-safe values only. List the whole `capabilities` array, since
    top-level keys replace the package default.
13. `knowledge.synonyms` and keyword entries: for free-text complaints that
    never contain an exact error text. Seed rows with
    `php artisan smart-ai:seed-kb keywords.csv --keywords`, where column A
    lists words that must all appear (in any order), e.g. `pan refund`, and map
    your users' spellings to those words, e.g.
    `'not' => ['nahi', 'nhi', 'नहीं']`. Longer words also match with a small
    spelling mistake ("incompleate"); set `knowledge.typo_tolerance` to false
    to require exact words. Measure the effect with `smart-ai:eval`; its
    "answerable by a data tool" line counts queries a tool would answer for a
    logged-in user.
14. `documents`: guides, policies and FAQs stored as passages with
    `smart-ai:ingest` (see "Documents" below). Set the default `audience`
    (`users` = logged-in only, `public` = guests too). For PDFs run
    `composer require smalot/pdfparser` in your app.
15. `ai` and `capabilities.document_answers` (or
    `SMART_AI_DOCUMENT_ANSWERS=true`): answers written by an LLM from your
    documents. Set `SMART_AI_DRIVER=anthropic` and `SMART_AI_API_KEY`, and run
    `composer require anthropic-ai/sdk`. Replace the old `ai` stub in your
    published config with the package's `ai` block. Tune
    `documents.retrieval.min_score`, `documents.answers` (guests, sources line,
    daily caps) and `responses.document_sources` per language.

16. `status_notices` and `capabilities.status_notices` (or
    `SMART_AI_STATUS_NOTICES`): known issues per service, posted with
    `php artisan smart-ai:notice post PAYMENTS "Payments are delayed; we expect
    them back by 6 PM." --text="hi:..."` and ended with
    `smart-ai:notice end PAYMENTS`. The service must be a category from
    `understanding.categories`. Add `StatusNoticeStrategy` as the first entry
    of `resolution.strategies` in your published config. Notices without
    `--minutes` end after `status_notices.default_minutes`; `--minutes=0`
    keeps one until it is ended. Admin screens can call
    `Notices\StatusNoticeManager::post()` / `end()`.

17. `facts`: values that change over time, such as a fee or the support email.
    Write them in knowledge base answers as `{{support_email}}` and set them
    with `php artisan smart-ai:fact set support_email "help@example.com"`.
    Use `--text="hi:..."` for other languages and `--from="2027-04-01 00:00"`
    to schedule a change. `smart-ai:fact list` shows current and scheduled
    values, `history <key>` the earlier ones, `remove <key>` withdraws one, and
    `check` lists facts that answers use but that have no value. A line whose
    fact has no value is left out, so keep each changeable value in a line of
    its own. Admin screens can call `Facts\FactManager`.

18. `playbooks` and `capabilities.playbooks` (or `SMART_AI_PLAYBOOKS=true`):
    status replies from the user's own records, such as a pending transfer.
    Each playbook names a category, message patterns, a reply and outcome per
    host status, and the texts; the keys are explained in the package config,
    and `tests/Fixtures/maddoxpay-config.php` has a complete example.
    - Try it first without `source`: the playbook's `samples` are served as
      made-up records, marked "Sample data", to every logged-in user. In the
      `production` environment they are never served.
    - Then write a class implementing `Core\Contracts\RecordSource` and name
      it in `source`. `recent()` and `find()` must only return records the user
      may see, and details must be safe to display. Leave a detail null when it
      is not known: the line that uses it is left out.
    - Turn on `features.server_escalation`, so a ticket raised from a record
      carries its facts (`EscalationRequest::$facts`).

19. `retrieval` and `capabilities.faq_search` (or `SMART_AI_FAQ_SEARCH=true`):
    FAQ answers found by meaning, through the `smart-ai-retrieval` service.
    1. Start the service with calibrated thresholds (its README, "Golden set"
       and "Calibrated thresholds into the service").
    2. Set `SMART_AI_RETRIEVAL_URL` and `SMART_AI_RETRIEVAL_TOKEN` (the
       service's `SERVICE_TOKEN`).
    3. Load the answers: `php artisan smart-ai:import-faq answers.xlsx` (below).
    4. `php artisan smart-ai:reindex`. It warns when the service has no
       calibrated thresholds; do not go live then.
    5. Turn the capability on. From now on every import updates the search too.

    If the service is down, messages are answered without it.

### Changing the answers

The answers live in an Excel sheet; the database is loaded from it.

```bash
php artisan smart-ai:export-faq answers.xlsx           # the current answers
# edit; set the status of finished rows to "approved"
php artisan smart-ai:import-faq answers.xlsx --check   # what would change, what is wrong
php artisan smart-ai:import-faq answers.xlsx           # load, then update the search
```

| Column | Meaning |
|---|---|
| `key` | Fixed name of the entry (`login-code-missing`). Lets you reword the question |
| `action` | `retire` removes the entry. `change` must find a stored entry, so it cannot add a second one. `add` or empty: create or update |
| `status` | Only `approved` rows are loaded; `draft` rows may be incomplete |
| `question`, `answer_en` | The master text |
| `answer_<language>`, `label_<language>` | Translations and short button texts, for every language in `locales` (`answer_hi_latn` for `hi-Latn`) |
| `translations_ok` | `yes`: the translations still fit the changed English answer |
| `phrasings` | Other ways to ask and exact error texts, separated by `;` |
| `source`, `approved_by`, `approved_on`, `review_by`, `note` | Where the answer comes from and who stands for it |

- When the English answer changes and a translation does not, the translation is
  no longer shown (users get the fallback language) until it is redone or
  confirmed with `translations_ok`.
- An import with errors saves nothing: a key or question used twice, a fact
  without a value, a translation with other facts or numbers than the English
  answer.
- The sheet can hold only the rows that change. `--replace` deletes every entry
  that is not in it.
- A sheet `Facts` (key, value) sets facts that have no value yet; later changes
  go through `smart-ai:fact`.
- Older sheets without `key` and `status` still load: every row, matched by
  question, phrasings also from a last line "Also asked as: a; b; c". To give
  these entries keys, export them and import the export once.

The config is merged one level deep: a top-level key in your file replaces the
package's value for that key entirely. The exception is `widget`, whose
sections keep their defaults for keys you leave out.

---

## 🔧 API Endpoints

### Message (`features.resolve_typed_messages` on)
```
POST /smart-assistant/message
```

**Request:** `{"text": "...", "source": "typed", "page_url": "...", "conversation_id": 12}`.
`source` is `typed` (default), `page_error` or `suggestion`. The response is
the same as for the error query below. It never creates a ticket.

### Error Query
```
POST /smart-assistant/help
```

**Request:**
```json
{
    "error_text": "Error message",
    "page_url": "https://example.com",
    "conversation_id": 12
}
```

`conversation_id` is the one from the previous response; it is only honoured
for the same user (or guest session) and while the conversation is active.

**Response** (protocol 1, with the legacy fields kept for one release):
```json
{
    "protocol": 1,
    "conversation_id": 12,
    "blocks": [
        { "type": "text", "format": "basic", "locale": "en", "text": "English solution" }
    ],
    "actions": [],
    "meta": { "source": "kb", "input_type": "valid", "category": "AEPS", "locale": "en" },
    "source": "kb",
    "answer_en": "English solution",
    "answer_hi": "Hindi solution",
    "input_type": "valid",
    "category": "AEPS"
}
```

After an unresolved reply or a request for a human, `actions` holds
`{"type": "action", "id": "escalate", "label": "Raise ticket", "confirm": true}`.

### Status notices

`GET /smart-assistant/notices?locale=<code>` returns the active known issues,
newest first (at most `status_notices.max_shown`):
`{protocol: 1, notices: [{id, service, blocks: [{type: "text", format: "basic", locale, text}]}]}`.
The widget calls it each time the panel opens and shows the notices above the
welcome text. Nothing is stored.

### Support Request (`features.server_escalation` on)
```
POST /smart-assistant/escalate
```

**Multipart form:** `message` (required unless files are attached),
`error_context` (page error the user picked, optional), `page_url` (optional),
`attachments[]` (files, limited by `escalation.attachments`). The user comes
from the session; identity fields in the form are ignored.

**Response** (`201` created, `422` rejected, `429` throttled by the host,
`503` failed; `401` for guests):
```json
{
    "conversation_id": 12,
    "status": "created",
    "message": "Your query has been registered successfully.",
    "reference": "MDXCID123456789",
    "view_url": "/customer-support/ticket/MDXCID123456789"
}
```

### Chat Message (`features.server_escalation` off)
```
POST /customer-support/raise/ticket
```

**FormData:**
- `maddox_id`: User ID
- `description`: Message text
- `attachment`: File (optional)

---

## 📁 File Structure

```
packages/smart-ai-assistant/
├── public/
│   ├── css/
│   │   └── assistant.css
│   └── js/
│       ├── ui-manager.js
│       ├── api-manager.js
│       ├── file-preview.js
│       └── assistant.js
├── resources/
│   └── views/
│       └── components/
│           └── widget.blade.php
├── src/
│   ├── Http/
│   │   └── Controllers/
│   ├── Models/
│   └── SmartAiAssistantServiceProvider.php
├── config/
│   └── smart-ai-assistant.php
├── database/
│   └── migrations/
└── routes/
    └── web.php
```

---

## 📄 Documents (`smart-ai:ingest`)

Store your own documents as searchable passages. With document answers on
(see "Document answers" below), questions that the knowledge base can't
answer get an answer written from them.

```bash
php artisan smart-ai:ingest docs/refund-policy.pdf [--title="Refund policy"] [--domain=PAN] [--audience=public]
php artisan smart-ai:ingest docs/                    # every supported file, subfolders included
php artisan smart-ai:documents [--all]               # list (active versions; --all adds archived)
php artisan smart-ai:documents archive "Refund policy"
```

Supported: PDF with a text layer (needs `smalot/pdfparser`; scanned PDFs need
OCR, which is not supported), DOCX, XLSX/XLS/CSV (row 1 is the header; each
row becomes "Header: value" lines), TXT/MD and HTML. Text is split into
passages of up to `documents.chunk_size` characters that never cross a
heading; each passage records its heading path.

The title defaults to the file name without extension. Ingesting the same
title again with a changed file adds a new version and archives the previous
one (old versions stay in the database). The same file again changes nothing,
except the audience when `--audience` differs. Add a file type by mapping its
extension to your own `TextExtractor` class in `documents.extractors`.

---

### Document answers

When the knowledge base has no answer, the assistant searches the active
documents. It sends the question, with personal data masked, and up to
`documents.answers.passages` passages to the LLM, which answers only from
them. The answer ends with "Source: <document titles>". In each of these cases
the user gets the usual "no answer yet" reply with "Raise ticket", as before:

- no passage contains at least `documents.retrieval.min_score` of the
  question's words (no LLM call is made then);
- a daily cap is reached;
- the model says the passages don't answer the question;
- the model declines, fails or times out (`ai.timeout`).

Guests get document answers only with `documents.answers.guests`, and only
from `public` documents.

Rollout:
1. `php artisan migrate`, then `composer require anthropic-ai/sdk` (and
   `smalot/pdfparser` for PDFs).
2. Ingest the documents, then measure:
   `php artisan smart-ai:eval queries.csv --baseline=before.json`. The
   "matching document passage" lines show how many queries would reach
   document answers. Raise or lower `min_score` until the matches look right.
3. Set `SMART_AI_DRIVER=anthropic`, `SMART_AI_API_KEY=...` and
   `SMART_AI_DOCUMENT_ANSWERS=true`. Ask a few real questions and check the
   stored conversations (`smart_ai_messages.data.documents` names the
   document versions used).

---

## 📈 Measuring coverage (`smart-ai:eval`)

Before adding rules, knowledge or AI, measure what the assistant answers today:

```bash
php artisan smart-ai:eval queries.csv --json=before.json
# ... add KB rows, patterns, a data tool ...
php artisan smart-ai:eval queries.csv --baseline=before.json
```

The file (CSV or Excel, row 1 a header) holds real user queries in column A,
optionally the expected outcome or source in B (`answered`, `unresolved`,
`clarify`, `escalate`, `kb`, `unknown`, ...) and the expected category in C.
Support tickets work well as a source. Each query is resolved like a typed
message from a new guest conversation; nothing is stored. The report shows
outcome and category shares, how many queries contain a data-tool entity, label
accuracy, and the most frequent unanswered queries (`--list=clarify` for
another outcome), with personal data masked. The query file itself holds real
customer text: keep it out of the repository and delete it after use.

## 🧪 Testing

### Manual Testing Checklist

- [ ] Panel opens with welcome message
- [ ] Error scanning detects errors
- [ ] Error tags are clickable
- [ ] Chat messages display correctly
- [ ] File attachment works
- [ ] Fullscreen preview opens
- [ ] Send button works
- [ ] API responses display
- [ ] With `server_escalation` on: a typed message creates a ticket and shows
      its reference; a second one within the host's limit shows the host's
      "please wait" message; a `.docx` or a file over the size limit is refused
      with a message; the page source has no `sa-user-*` inputs
- [ ] Replies have no "Solution" / "हिंदी में" headings and show one language:
      English for an English question, Hindi for a Devanagari one, Hinglish
      for "mATM par device kaise register karen"; "hello" after a Hindi
      message stays Hindi; the header menu (Auto / English / हिंदी / Hinglish)
      overrides this and is remembered after a reload. The same greeting
      twice, or the same error twice, gets the exit message, also after
      navigating to another page in the same tab
- [ ] "Raise ticket" appears inside the reply bubble (labelled in the reply
      language), not in a separate "Still need help?" bubble; clicking it
      adds the "This will be sent to our support team" confirmation below
- [ ] With `resolve_typed_messages` on: a typed greeting gets a reply and no
      ticket; an unknown problem gets the reply plus a "Raise ticket" button;
      the button shows what will be sent; "Cancel" sends nothing; "Send to
      support" creates one ticket and shows its reference; typing "talk to an
      agent" offers the button; a screenshot sent without text offers the
      button; an older "Raise ticket" button is disabled after a new message
- [ ] Branding from `widget.branding` (title, welcome texts, footer, colours)
      with no customised view in `resources/views/vendor/smart-ai-assistant`
- [ ] Error tags appear for the same page errors as before (AEPS modal
      errors, `.alert-danger`), not for "Loading...", form validation or labels
- [ ] With a Bootstrap modal open, the chat input can be clicked and typed in
      (`bootstrap_modal_compat`)
- [ ] With `data_tools` on: "status of <your reference>" shows a Transaction
      card (reference, service, type, amount, status, date); a reference of a
      user outside your downline, and a made-up reference, both get "I couldn't
      find that reference in your account" with a "Raise ticket" button; the
      log has one "Smart assistant data tool" line per lookup
- [ ] Status notices: after `smart-ai:notice post <CATEGORY> "..."`, opening
      the panel shows the notice above the welcome text (in the language from
      the header menu); a message in that category gets "This looks related to
      a known issue…" once, and the next message is answered as usual;
      `smart-ai:notice end <CATEGORY>` removes it on the next panel open
- [ ] Mobile responsive works
- [ ] No console errors

### Browser Testing

- Chrome 90+
- Firefox 88+
- Safari 14+
- Edge 90+
- Mobile browsers

---

## 🐛 Troubleshooting

### Changes not appearing?
1. Clear all Laravel caches
2. Republish assets with `--force`
3. Hard refresh browser

### JavaScript errors?
1. Check all 4 JS files are loaded
2. Verify load order in widget.blade.php
3. Check browser console

### Styles not applying?
1. Verify CSS file is loaded
2. Check for CSS conflicts
3. Inspect elements in DevTools

See [DEPLOYMENT_GUIDE.md](DEPLOYMENT_GUIDE.md) for more troubleshooting tips.

---

## 📊 Version History

### v2.0.0 (2025-12-04)
- Complete UI/UX overhaul
- Modular JavaScript architecture
- File attachment system
- Fullscreen preview modal
- Modern chat interface
- Comprehensive documentation

### v1.0.0 (2025-11-29)
- Initial release
- Basic error detection
- Simple chat interface

See [CHANGELOG.md](CHANGELOG.md) for detailed history.

---

## 🏗️ Architecture

### Modular Design

- **ui-manager.js** - UI interactions and state
- **api-manager.js** - Backend communications
- **file-preview.js** - File handling and preview
- **assistant.js** - Main controller

### Data Flow

```
User Action → UI Manager → API Manager → Backend
                ↓              ↓
         Update UI ← Parse Response
```

See [ARCHITECTURE.md](ARCHITECTURE.md) for detailed diagrams.

---

## 🎓 Learning Resources

### For Developers
1. Start with [QUICK_REFERENCE.md](QUICK_REFERENCE.md)
2. Study [ARCHITECTURE.md](ARCHITECTURE.md)
3. Review code comments in JS files

### For Designers
1. Review [assistant.css](public/css/assistant.css)
2. Check color palette in docs
3. Inspect animations

### For Testers
1. Follow testing checklist above
2. Test on multiple browsers
3. Test error scenarios

---

## 🤝 Contributing

This is a proprietary package for Maddox Pay. Internal contributions welcome.

### Development Workflow

1. Make changes in `packages/smart-ai-assistant/`
2. Test locally
3. Publish assets
4. Test in browser
5. Document changes

---

## 📄 License

Proprietary - Maddox Pay

---

## 👥 Credits

**Developed for:** Maddox Pay  
**Version:** 2.0.0  
**Last Updated:** December 4, 2025  

---

## 📞 Support

For issues or questions:

1. Check documentation files
2. Review troubleshooting section
3. Check browser console
4. Contact development team

---

## 🎯 Roadmap

### Future Enhancements
- [ ] Voice input support
- [ ] Multi-language support (beyond EN/HI)
- [ ] Advanced analytics
- [ ] Custom themes
- [ ] Keyboard shortcuts
- [ ] Search history
- [ ] Export chat history

---

## 🌟 Why Choose Smart AI Assistant?

### Before
- Basic error detection
- Simple UI
- Limited functionality
- No file support
- Minimal documentation

### After (v2.0)
- ✅ Advanced error detection with tags
- ✅ Modern, premium UI
- ✅ Full file attachment system
- ✅ Fullscreen previews
- ✅ Comprehensive documentation
- ✅ Mobile responsive
- ✅ Smooth animations
- ✅ Bilingual support

---

**Ready to get started?** Check out [DEPLOYMENT_GUIDE.md](DEPLOYMENT_GUIDE.md)!

---

*Built with ❤️ for Maddox Pay*  
*Powered by Maddox AI*
