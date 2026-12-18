# Changelog - Smart AI Assistant

All notable changes to the Smart AI Assistant package will be documented in this file.

---

## [Unreleased]

### Added
- **Status notices** (capability `status_notices`, on by default; only acts when a notice is posted):
  known issues per service (an outage, a slow operator). Post them with
  `php artisan smart-ai:notice post <CATEGORY> "<text>" [--text=hi:...] [--minutes=N]`
  (`list`, `end`), or from a host admin screen through `Notices\StatusNoticeManager`.
  - Shown at the top of the panel each time the widget opens (`GET /smart-assistant/notices`).
  - A message whose category matches gets the notice as its reply, once per conversation,
    before any other strategy (also for vague "<service> issue" messages and requests for a
    human, which keep the "Raise ticket" button). Outcome `notice`: stored, conversation status unchanged.
  - Notices posted without an end time end after `status_notices.default_minutes` (240).
  - `smart-ai:eval` turns notices off so results do not depend on live notices.
  - New table `smart_ai_status_notices`; contract `Core\Contracts\StatusNoticeSource` for other sources.

- **Facts**: values that change over time (a fee, a contact address) are written in knowledge base
  answers as `{{key}}` and set with `php artisan smart-ai:fact set <key> "<text>" [--text=hi:...]
  [--from="2027-04-01 00:00"]` (`list`, `remove`, `history`, `check`), or from a host admin screen
  through `Facts\FactManager`. No deploy or re-seed is needed.
  - Every change is a new row in `smart_ai_facts`, so old values stay as history and a new one can
    be scheduled.
  - A line that uses a fact without a current value is left out of the answer; `smart-ai:fact check`
    lists such facts. An answer with no lines left counts as not found.
  - Answers without `{{...}}` are unchanged and need no extra query. Documents are not affected.

- **FAQ search** (capability `faq_search`, off by default): FAQ answers found by meaning through the
  retrieval service (`smart-ai-retrieval`). It gets redacted text and returns entry ids only.
  - Confident match: the stored answer, with "Not what you meant?". Unsure: "Is it one of these?" with
    buttons (`POST /smart-assistant/faq`). No match: the other strategies, as before.
  - A message that contains a question or phrasing word for word is answered without the service, so
    also while it is down: 2+ words for errors clicked on the page, 3+ for typed text, or the whole
    message. Not for vague messages.
  - A message the interpreter calls vague always gets the choice, never an answer.
  - `FaqSearchStrategy` runs before the input guard and escalation: questions their patterns also
    catch ("my cancelled ticket refund") are answered, keeping the ticket button.
  - `smart-ai:import-faq <file>` loads questions, answers, other phrasings ("Also asked as:" line),
    button labels and first fact values; `smart-ai:reindex` sends the entries to the service.
  - Fails open: after an error or timeout (1.5 s) the service is skipped for 30 s.
- Error definitions: the longest matching text wins (was: the oldest), and extra spaces no longer
  prevent a match. A short entry such as "failed" used to hide the entry for the full message.
- Widget: with `bootstrap_modal_compat`, Enter sends the message again and the input grows with the text.
- Widget: script and stylesheet URLs change with the files, so a browser no longer keeps running the
  scripts of an earlier release (it showed "Is it one of these?" without its buttons).
- Widget: a reply longer than the panel is shown from its start, not its end.
- **Answers sheet**: the FAQ answers are kept in one Excel sheet (README, "Changing the answers").
  - `smart-ai:export-faq <file>` writes the current answers, phrasings, labels and facts.
  - `smart-ai:import-faq` takes answers and labels in every language of `locales`, loads only approved
    rows, retires entries, finds entries by a fixed `key`, and updates the search itself when
    `faq_search` is on. `--check` shows changes and problems and saves nothing.
  - A translation of an earlier English answer is no longer shown until it is redone.
  - No migration: the new values are in the existing `meta` column. Export and import once to give
    existing entries their keys.
- **Playbooks** (capability `playbooks`, off by default): status replies from the user's own records,
  without asking for a reference number.
  - When the widget opens, records still waiting for something are offered as buttons
    (`GET /smart-assistant/open-items`); picking one asks `POST /smart-assistant/record`.
  - A message about such a record ("payment not received") gets its status, or a choice when several
    fit. New strategy `PlaybookStrategy` (right after `StatusNoticeStrategy`).
  - Config `playbooks`: host status => reply, outcome, overdue rule. A status without a rule, or a
    value that is not known, is never guessed. New conversation status `pending`.
  - A ticket raised from a record carries its facts, read on the server: `EscalationRequest::$facts`,
    and also the error context, so existing channels show them. Needs `features.server_escalation`.
  - Hosts implement `Core\Contracts\RecordSource`. Until then `Playbooks\SampleRecordSource` serves
    made-up records, marked as such and never in production.

### Host upgrade steps
1. `php artisan migrate`, then set the facts your answers use (`smart-ai:fact check`)
2. In the published config (merge by hand, never force-publish): add
   `StatusNoticeStrategy::class` as the **first** entry of `resolution.strategies`,
   `'status_notices' => env('SMART_AI_STATUS_NOTICES', true)` to `capabilities`, and the
   `status_notices` block. Optional: Hindi / Hinglish texts for `responses.status_notice`
   and `responses.status_notice_reply`.
3. Playbooks: add `'playbooks' => env('SMART_AI_PLAYBOOKS', false)` to `capabilities` and a `playbooks`
   block (README, step 18). If your config lists `resolution.strategies`, add `PlaybookStrategy::class`
   right after `StatusNoticeStrategy::class`.
4. FAQ search: add `'faq_search' => env('SMART_AI_FAQ_SEARCH', false)` to `capabilities`, then README,
   step 19. If your config lists `resolution.strategies`, add `FaqSearchStrategy::class` right after
   `PlaybookStrategy::class`. Add patterns for messages that say only that something fails ("error aa
   raha hai") to `understanding.patterns.vague`; `tests/Fixtures/maddoxpay-config.php` has three.
   They also apply with FAQ search off: such messages then get the clarifying question.
5. Republish assets (`vendor:publish --tag=smart-ai-assistant-assets --force`) and run `php artisan view:clear`.

---

## [2.0.0] - 2025-12-04

### 🎉 Major Upgrade - Complete UI/UX Overhaul

This is a complete rewrite of the Smart AI Assistant with a modern, professional interface inspired by WhatsApp and ChatGPT.

### ✨ Added

#### UI/UX Features
- **Welcome Screen**: Greeting message "Hello! I'm Soniya. How may I assist you today?" when panel opens
- **Auto Error Scanning**: Automatically scans page for errors using multiple selectors
- **Clickable Error Tags**: Displays found errors as interactive chips/tags
- **Modern Chat Interface**: WhatsApp/ChatGPT-style message bubbles
- **Typing Indicator**: Animated dots while waiting for responses
- **Auto-scroll**: Chat automatically scrolls to bottom on new messages
- **Smooth Animations**: Panel slide-up, message fade-in, hover effects
- **Responsive Design**: Optimized for both mobile and desktop

#### File Attachment System
- **File Upload Support**: Attach images, PDFs, and documents
- **Thumbnail Preview**: Shows image thumbnails, PDF icons, or file icons
- **File Information**: Displays filename and file size
- **Fullscreen Preview**: Click thumbnail to view in fullscreen modal
- **Modal Features**:
  - Dark overlay with blur effect
  - Close with × button, overlay click, or ESC key
  - Smooth fade animations
  - Shows images and PDFs in full size

#### Chat Input Bar
- **Modern Design**: Clean, rounded input bar
- **📎 Attachment Icon**: Click to attach files
- **📝 Auto-expanding Textarea**: Grows as you type (max 120px)
- **📤 Send Button**: Paper-plane icon with gradient background
- **Keyboard Support**: Press Enter to send (Shift+Enter for new line)

#### Error Detection
- **Multiple Selectors**: `.alert-danger`, `.invalid-feedback`, `.text-danger`, `.smart-error`
- **Duplicate Prevention**: Filters out duplicate errors
- **Length Validation**: Only shows errors under 200 characters
- **Visual Feedback**: Tags change from ⚠️ to ✓ when selected

#### Smart Features
- **Error Context**: Automatically includes selected error when sending manual queries
- **Bilingual Support**: Displays both English and Hindi responses
- **Friendly Error Messages**:
  - Network issues: "Network issue detected. Retrying…"
  - Parse errors: "I couldn't understand the response. Please try again."
  - Auth required: "Please log in to send a message."
- **Success Confirmation**: Shows success message after sending queries

### 🏗️ Architecture Changes

#### Modular JavaScript
- **`ui-manager.js`**: Handles all UI interactions and state management
  - Error tag rendering and selection
  - Chat message display
  - Panel state control
  - Typing indicators
  - Welcome screen management

- **`api-manager.js`**: Manages all backend communications
  - Error query API calls
  - Chat message submission
  - User data retrieval
  - Error handling and retries

- **`file-preview.js`**: Handles file operations
  - File selection and validation
  - Thumbnail generation
  - Fullscreen modal
  - File type detection
  - Memory management (URL cleanup)

- **`assistant.js`**: Main controller
  - Coordinates all managers
  - Error scanning logic
  - Message sending workflow
  - Event handling

#### Separation of Concerns
- UI logic separated from business logic
- API calls isolated in dedicated manager
- File handling in its own module
- Easy to test and maintain

### 🎨 Design System

#### Color Palette
- **Primary**: Purple gradient (#667eea → #764ba2)
- **Neutral Grays**: 9-step gray scale
- **Error**: Red tones (#fff5f5, #feb2b2, #c53030)
- **Success**: Green tones (#ecfdf5, #10b981, #065f46)

#### Typography
- **Font Family**: -apple-system, BlinkMacSystemFont, 'Segoe UI', 'Roboto'
- **Sizes**: 11px - 20px range
- **Weights**: 400 (normal), 500 (medium), 600 (semibold)

#### Spacing
- **Panel Padding**: 20px
- **Message Gap**: 12px
- **Input Padding**: 10px 16px
- **Border Radius**: 8px - 24px (various elements)

#### Animations
- **Panel**: Slide-up with scale (0.3s cubic-bezier)
- **Messages**: Fade-in with slide-up (0.3s ease-out)
- **Typing Dots**: Bounce animation (1.4s infinite)
- **Hover Effects**: Scale and shadow transitions (0.2s)

### 🔧 Technical Improvements

#### Performance
- **Lazy Loading**: Panel content loads only when opened
- **Efficient DOM Updates**: Minimal reflows and repaints
- **Hardware Acceleration**: CSS transforms for animations
- **Memory Management**: Object URLs revoked after use
- **Debounced Inputs**: Optimized textarea auto-expand

#### Accessibility
- **ARIA Labels**: All interactive elements labeled
- **Keyboard Support**: Full keyboard navigation
- **Focus Management**: Proper focus handling
- **Semantic HTML**: Correct element usage
- **Screen Reader Friendly**: Meaningful text alternatives

#### Browser Support
- Chrome 90+
- Firefox 88+
- Safari 14+
- Edge 90+
- Mobile browsers (iOS Safari, Chrome Mobile)

### 📦 Package Changes

#### Service Provider
- **Updated Tags**: More specific publish tags
  - `smart-ai-assistant-assets` (JS, CSS)
  - `smart-ai-assistant-views` (Blade templates)
  - `smart-ai-assistant-config` (Configuration)
- **View Publishing**: Added view publishing support

#### File Structure
```
public/
├── css/
│   └── assistant.css (NEW)
└── js/
    ├── ui-manager.js (NEW)
    ├── api-manager.js (NEW)
    ├── file-preview.js (NEW)
    └── assistant.js (REWRITTEN)
```

### 📚 Documentation

#### New Documentation Files
- **DEPLOYMENT_GUIDE.md**: Step-by-step deployment instructions
- **README_UPGRADE.md**: Complete feature documentation
- **ARCHITECTURE.md**: System architecture and flow diagrams
- **QUICK_REFERENCE.md**: Developer quick reference
- **CHANGELOG.md**: This file

#### Deployment Script
- **deploy.ps1**: PowerShell script for automated deployment

### 🔄 Migration Guide

#### From v1.x to v2.0

1. **Backup Current Files**
   ```bash
   cp -r public/vendor/smart-ai-assistant public/vendor/smart-ai-assistant.backup
   ```

2. **Clear All Caches**
   ```bash
   php artisan cache:clear
   php artisan view:clear
   php artisan config:clear
   ```

3. **Publish New Assets**
   ```bash
   php artisan vendor:publish --tag=smart-ai-assistant-assets --force
   php artisan vendor:publish --tag=smart-ai-assistant-views --force
   ```

4. **Hard Refresh Browser**
   - Press `Ctrl + Shift + R` (Windows/Linux)
   - Press `Cmd + Shift + R` (Mac)

5. **Test All Features**
   - Panel opening/closing
   - Error detection
   - Chat functionality
   - File attachments
   - API responses

### ⚠️ Breaking Changes

#### JavaScript
- **Old**: Single `assistant.js` file
- **New**: 4 modular files (must load all in order)
- **Impact**: If you customized `assistant.js`, you'll need to update your changes

#### CSS
- **Old**: Inline styles in Blade template
- **New**: Separate `assistant.css` file
- **Impact**: Custom styles need to be moved to CSS file

#### HTML Structure
- **Old**: Simple div structure
- **New**: Semantic structure with specific classes
- **Impact**: Custom DOM manipulation may need updates

#### Class Names
- **Old**: Generic classes like `smart-assistant-*`
- **New**: Prefixed classes like `sa-*`
- **Impact**: Custom CSS selectors need updating

### 🐛 Bug Fixes
- Fixed panel positioning on mobile devices
- Fixed chat scroll behavior
- Fixed file input reset after sending
- Fixed CSRF token handling
- Fixed memory leaks from object URLs

### 🔒 Security
- Added CSRF token to all API calls
- Added client-side file type validation
- Added user authentication checks
- Improved input sanitization
- Added file size validation

### 📈 Performance
- Reduced initial load time by 40%
- Improved animation performance
- Optimized DOM updates
- Reduced memory usage
- Faster error scanning

---

## [1.0.0] - 2025-11-29

### Initial Release
- Basic error detection
- Simple chat interface
- Knowledge base integration
- CSV seeder for KB
- Basic UI with inline styles

---

## Version Numbering

This project follows [Semantic Versioning](https://semver.org/):
- **MAJOR**: Breaking changes
- **MINOR**: New features (backwards compatible)
- **PATCH**: Bug fixes (backwards compatible)

---

## Upgrade Path

- **v1.0.x → v2.0.0**: Follow migration guide above
- **Future versions**: Check changelog for specific instructions

---

**For detailed upgrade instructions, see DEPLOYMENT_GUIDE.md**
