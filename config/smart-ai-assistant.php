<?php
return [
    // Middleware applied to package routes. Keep 'web' (session + CSRF) and add
    // the host app's auth middleware, e.g. ['web', 'auth'] or ['web', 'sentinel.auth'].
    'middleware' => ['web'],

    // Class that tells the package who the current user is. It must implement
    // Subodh\SmartAiAssistant\Core\Contracts\UserContextResolver. The default
    // uses Laravel's auth guard; hosts with other authentication (e.g. Sentinel)
    // provide their own class.
    'user_resolver' => \Subodh\SmartAiAssistant\Support\LaravelAuthUserContextResolver::class,

    // Class that masks personal data (phone, email, PAN, Aadhaar, account
    // numbers) in user text before it is stored. It must implement
    // Subodh\SmartAiAssistant\Core\Contracts\Redactor.
    'redactor' => \Subodh\SmartAiAssistant\Support\DefaultRedactor::class,

    // Requests per minute to the assistant endpoints. The per-session limit is
    // the main one; the per-IP limit is a generous backstop because many users
    // can share one IP (office NAT, or a load balancer that is not trusted).
    'rate_limit' => [
        'per_session' => env('SMART_AI_RATE_LIMIT_PER_SESSION', 30),
        'per_ip'      => env('SMART_AI_RATE_LIMIT_PER_IP', 300),
    ],

    // Stored conversations. The widget sends back the conversation id it got,
    // so one chat is one conversation; an id that belongs to someone else or
    // has been idle too long starts a new conversation.
    'conversations' => [
        // Minutes without messages after which a new conversation starts
        'idle_minutes' => 120,

        // Days to keep conversations; smart-ai:prune deletes older ones.
        // null keeps them forever (the command then does nothing).
        'retention_days' => env('SMART_AI_RETENTION_DAYS'),
    ],

    // Support requests ("Raise Ticket") sent to POST /smart-assistant/escalate.
    'escalation' => [
        // Class that hands the request to the host's support system. It must
        // implement Subodh\SmartAiAssistant\Core\Contracts\EscalationChannel.
        // The default rejects every request; LogEscalationChannel only writes
        // to the log (for development).
        'channel' => \Subodh\SmartAiAssistant\Escalation\NullEscalationChannel::class,

        // Longest message the user may type (characters)
        'max_message_length' => 1000,

        // Files the user may attach; keep these within the host's own limits
        'attachments' => [
            'mimes'     => ['jpg', 'jpeg', 'png', 'pdf'],
            'max_kb'    => 2048,
            'max_files' => 2,
        ],
    ],

    // Switches for features that are being rolled out
    'features' => [
        // true: the widget sends typed messages and attachments to
        // /smart-assistant/escalate, and 'escalation.channel' handles them.
        // false: the widget posts them to the host's own ticket endpoint as
        // before, using identity fields rendered into the page.
        'server_escalation' => env('SMART_AI_SERVER_ESCALATION', false),

        // true: typed messages go to the assistant (/smart-assistant/message)
        // first; it answers, asks once for details, or offers "Raise ticket",
        // and a ticket is only created when the user confirms.
        // false: every typed message that passes the widget's own checks
        // becomes a ticket straight away.
        'resolve_typed_messages' => env('SMART_AI_RESOLVE_TYPED_MESSAGES', false),
    ],

    // Knowledge domain searched by the knowledge base and recorded on
    // conversations (the "service" column of the KB table).
    'default_service' => env('SMART_AI_DEFAULT_SERVICE', 'general'),

    // Where answers come from, tried in order; the first that finds anything answers.
    'knowledge' => [
        'sources' => [
            // Entries whose text appears in the message (e.g. page error texts)
            \Subodh\SmartAiAssistant\Knowledge\DatabaseKnowledgeSource::class,
            // Entries whose words all appear in the message, in any order
            // (seeded with smart-ai:seed-kb --keywords)
            \Subodh\SmartAiAssistant\Knowledge\KeywordKnowledgeSource::class,
        ],

        // For keyword entries: word => spellings, synonyms and translations
        // that count as that word, e.g. 'refund' => ['refnd', 'reimbursement'].
        // Single words only; variants are matched case-insensitively.
        'synonyms' => [],

        // Keyword words of 5+ Latin letters also match with a small spelling
        // mistake (same first letter; 1 edit, 2 for words over 8 letters).
        'typo_tolerance' => true,
    ],

    // Host documents (guides, policies, FAQs) stored with smart-ai:ingest and
    // split into passages. With the 'document_answers' capability, questions
    // the knowledge base can't answer get an answer written from them.
    'documents' => [
        // Who may get answers from a newly ingested document unless
        // --audience says otherwise: 'users' (logged-in only) or 'public'
        'audience' => 'users',

        // Longest passage in characters. Passages keep whole paragraphs where
        // they fit and never cross a heading.
        'chunk_size' => 1500,

        // File extension => class implementing
        // Subodh\SmartAiAssistant\Core\Contracts\TextExtractor. Entries add to
        // or replace the defaults (pdf, docx, xlsx, xls, csv, txt, md, html,
        // htm; see DocumentIngester::DEFAULT_EXTRACTORS); null removes one.
        // PDF files need: composer require smalot/pdfparser
        'extractors' => [],

        // Finding passages for a message
        'retrieval' => [
            // Share of the message's search words (0–1) a passage must
            // contain to be used; tune it with smart-ai:eval
            'min_score' => 0.4,

            // Words left out of searches besides common English ones
            // (DocumentKnowledgeSource::DEFAULT_STOPWORDS), e.g. romanised
            // filler words of your users' language
            'stopwords' => [],
        ],

        // Answers written from passages ('document_answers' capability)
        'answers' => [
            // Passages sent with each question
            'passages' => 3,

            // false: only logged-in users get document answers (and they may
            // see 'users' and 'public' documents); true: guests too ('public' only)
            'guests' => false,

            // Add a "Source: <document titles>" line (responses.document_sources)
            'show_sources' => true,

            // Caps on LLM calls per calendar day, overall and per logged-in
            // user (guests count only towards the overall cap); null = no cap
            'daily_limit'          => 1000,
            'per_user_daily_limit' => 30,
        ],
    ],

    // Features the host enables. Strategies that need a disabled capability
    // are skipped.
    'capabilities' => [
        'knowledge'  => true,
        'escalation' => true,
        // Answers from host data through the data_tools below
        'data_tools' => env('SMART_AI_DATA_TOOLS', false),
        // Answers written by an LLM from ingested documents (needs 'ai' below)
        'document_answers' => env('SMART_AI_DOCUMENT_ANSWERS', false),
        // Known issues per service (status_notices below): shown when the
        // widget opens and as the reply to a message about that service
        'status_notices' => env('SMART_AI_STATUS_NOTICES', true),
        // Status of the user's own records (playbooks below), in replies and
        // when the widget opens
        'playbooks' => env('SMART_AI_PLAYBOOKS', false),
        // FAQ answers found by meaning, through the service under 'retrieval'
        'faq_search' => env('SMART_AI_FAQ_SEARCH', false),
    ],

    // Known issues per service (an outage, a slow operator), posted with
    // smart-ai:notice or Notices\StatusNoticeManager. A notice's service is a
    // category tag from understanding.categories; a message in that category
    // gets the notice once per conversation, before any other answer.
    'status_notices' => [
        // Class implementing Subodh\SmartAiAssistant\Core\Contracts\StatusNoticeSource
        'source' => \Subodh\SmartAiAssistant\Notices\DatabaseStatusNoticeSource::class,

        // A notice posted without an end time ends after this many minutes,
        // so a forgotten one does not stay up; null = until ended by hand
        'default_minutes' => 240,

        // Most notices shown when the widget opens (newest first)
        'max_shown' => 3,

        // Longest notice text per language (characters)
        'max_length' => 500,
    ],

    // Values that change over time (fees, contact details), set with
    // smart-ai:fact or Facts\FactManager and written in knowledge base answers
    // as {{key}}. A line that uses a fact without a current value is left out.
    'facts' => [
        // Class implementing Subodh\SmartAiAssistant\Core\Contracts\FactSource
        'source' => \Subodh\SmartAiAssistant\Facts\DatabaseFactSource::class,

        // Longest text per language (characters)
        'max_length' => 500,
    ],

    // The service that finds FAQ entries by meaning (smart-ai-retrieval). It
    // gets redacted text and returns ids; the answers stay here. Entries come
    // from smart-ai:import-faq; smart-ai:reindex sends them to the service.
    'retrieval' => [
        // Class implementing Subodh\SmartAiAssistant\Core\Contracts\FaqSearch
        'search' => \Subodh\SmartAiAssistant\Faq\HttpFaqSearch::class,

        'url'   => env('SMART_AI_RETRIEVAL_URL', 'http://127.0.0.1:8001'),
        'token' => env('SMART_AI_RETRIEVAL_TOKEN'),

        // Seconds a user's message waits for the service
        'timeout'         => 1.5,
        'connect_timeout' => 0.5,

        // After a failure the service is left alone for this many seconds and
        // messages are answered without it
        'retry_after' => 30,

        // Most entries offered as "Is it one of these?"
        'choices' => 3,

        // Seconds smart-ai:reindex may take
        'index_timeout' => 120,
    ],

    // What to say about the user's own records (a transfer, an application), by
    // status. Name => playbook:
    //   category:    tag from understanding.categories the message must have
    //   patterns:    regexes (use /iu); one must match, except for vague
    //                messages, which get the open records if there are any
    //   source:      class implementing Core\Contracts\RecordSource. Without it
    //                Playbooks\SampleRecordSource serves 'samples' (a list of
    //                id, status, minutes_ago, details); never in production
    //   recent_days: how far back finished records are offered (default 7)
    //   statuses:    host status => reply (a key of 'texts'), outcome (pending,
    //                answered, unresolved = offers a ticket), and optionally
    //                open (true: offered when the widget opens), ticket (a key of
    //                'texts': label of a ticket button), and overdue (minutes,
    //                reply, outcome) used once the record is that old
    //   texts:       key => text per language. 'label' is the button of a record.
    //                :date and the record's details (:amount) are filled in, and
    //                {{key}} from the facts; a line with an unknown value is left out
    'playbooks' => [],

    // Open records offered when the widget opens (playbooks with open statuses)
    'open_items' => [
        'max_shown' => 3,
    ],

    // Host DataTool classes (Subodh\SmartAiAssistant\Core\Contracts\DataTool),
    // tried in order. A tool runs for a logged-in user when every argument in
    // its argumentSchema() was found by understanding.entities, and only after
    // its authorize() allows it.
    'data_tools' => [],

    // How a message is resolved: strategies run in this order and the first
    // one that answers wins (keep a fallback last); then every guard runs.
    'resolution' => [
        'strategies' => [
            // Before the input guard, so "<service> not working" gets the notice too
            \Subodh\SmartAiAssistant\Strategies\StatusNoticeStrategy::class,
            // Before the input guard, so "<service> issue" shows the user's open records
            \Subodh\SmartAiAssistant\Strategies\PlaybookStrategy::class,
            // Before the guard and escalation, whose patterns also catch FAQ questions
            \Subodh\SmartAiAssistant\Strategies\FaqSearchStrategy::class,
            \Subodh\SmartAiAssistant\Strategies\InputGuardStrategy::class,
            \Subodh\SmartAiAssistant\Strategies\ExplicitEscalationStrategy::class,
            \Subodh\SmartAiAssistant\Strategies\DataToolStrategy::class,
            \Subodh\SmartAiAssistant\Strategies\KnowledgeLookupStrategy::class,
            \Subodh\SmartAiAssistant\Strategies\DocumentAnswerStrategy::class,
            \Subodh\SmartAiAssistant\Strategies\FallbackStrategy::class,
        ],
        'guards' => [
            \Subodh\SmartAiAssistant\Resolution\Guards\ClarifyOnceGuard::class,
            \Subodh\SmartAiAssistant\Resolution\Guards\LoopGuard::class,
        ],
    ],

    // Host vocabulary for the rule-based interpreter.
    'understanding' => [
        // Regexes per input type; a type listed here replaces its default list
        // (see InputClassifier::DEFAULT_PATTERNS). Types: greeting, vague,
        // noise, abuse_mild, abuse_severe, escalation_request. Use the /u flag.
        'patterns' => [],

        // Category tag => keywords (whole words, plural "s" allowed), e.g.
        // 'PAYMENTS' => ['payment', 'refund']. The first match is the category.
        'categories' => [],

        // Values to pick out of messages for data tools: entity name => regex.
        // The first capture group (or the whole match) is the value, e.g.
        // 'reference_id' => '/\b(TXN[0-9]{10})\b/i'.
        'entities' => [],
    ],

    // Reply texts; a key listed here replaces its default
    // (see ResponseCatalog::DEFAULTS). Each key holds a text per language
    // code from 'locales' below, e.g. ['en' => ..., 'hi' => ...].
    'responses' => [],

    // Reply languages. Every reply is shown in one language: the one picked
    // in the widget's language menu (shown with 2+ languages), else the
    // language the message is written in, else the one used earlier in the
    // conversation, else 'default'. Knowledge base answers use the codes
    // 'en' (answer_en) and 'hi' (answer_hi).
    'locales' => [
        'default' => 'en',

        // Language code => settings:
        //   label:    name in the language menu
        //   script:   Unicode script (e.g. 'Devanagari'); a message written
        //             mostly in it is in this language
        //   patterns: regexes (use /iu) for words that mark the language in
        //             Latin letters, e.g. romanised Hindi; one match is enough
        //   fallback: language shown when a text has no translation in this
        //             one (default: 'default')
        // A language with neither script nor patterns takes messages of 3+
        // words that match no other language.
        'available' => [
            'en' => ['label' => 'English'],
        ],
    ],

    // The chat widget. Each section you set replaces only the keys you list;
    // missing keys keep their defaults (see Support\WidgetConfig::DEFAULTS).
    'widget' => [
        // Texts and colours (colours as #rgb or #rrggbb)
        'branding' => [
            'title'            => 'Support assistant',
            'icon'             => '🤖',
            'welcome_title'    => 'Hello!',
            'welcome_subtitle' => 'How may I assist you today?',
            'footer'           => null,  // null hides the footer
            'primary_color'    => '#667eea',
            'secondary_color'  => '#764ba2',
        ],

        // Parts of the widget to show
        'features' => [
            'page_scan'   => true,  // find error messages on the page and offer them
            'attachments' => true,  // file attach button
            'screenshot'  => true,  // screenshot button
            // Workarounds for Bootstrap modals that steal focus from the chat
            // input, and for page scripts that disable all inputs
            // (public/js/host-compat.js)
            'bootstrap_modal_compat' => false,
        ],

        // Starter questions shown under the welcome text; sent as if typed.
        // Only shown with features.resolve_typed_messages on.
        'suggestions' => [],

        // How error messages are found on the page
        'page_scan' => [
            // Element ids whose text is always an error
            'ids'             => [],
            // Containers that always hold errors
            'selectors'       => ['.alert-danger', '.smart-error'],
            // Containers that hold errors only after the ignore rules below
            'soft_selectors'  => ['.text-danger'],
            'ignore_classes'  => ['invalid-feedback', 'help-block', 'placeholder'],
            'ignore_ids'      => [],
            // JavaScript regular expressions (case-insensitive) for texts that
            // are labels or placeholders, not errors
            'ignore_patterns' => ['^(loading\.*|please\s+wait|processing)$'],
        ],
    ],

    // The LLM that writes document answers. Only the redacted question and
    // the retrieved passages are sent to it.
    'ai' => [
        // 'null' (no LLM), 'anthropic' (Claude; composer require
        // anthropic-ai/sdk), or a class implementing
        // Subodh\SmartAiAssistant\Core\Contracts\AnswerGenerator
        'driver'  => env('SMART_AI_DRIVER', 'null'),
        'api_key' => env('SMART_AI_API_KEY'),
        'model'   => env('SMART_AI_MODEL', 'claude-opus-5-5'),

        // How much the model thinks before answering: low, medium, high
        'effort'     => env('SMART_AI_EFFORT', 'low'),
        'max_tokens' => 4096,

        // Seconds to wait for an answer (per try), and extra tries on
        // network errors, rate limits and overload
        'timeout'     => 20,
        'max_retries' => 1,

        // 'default': if the model declines a question for policy reasons,
        // the API retries it on its default fallback model. null turns it off.
        'fallbacks' => 'default',
    ],
];
