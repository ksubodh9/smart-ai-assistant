<?php

namespace Subodh\SmartAiAssistant\Http;

use Closure;
use Illuminate\Http\Request;
use Subodh\SmartAiAssistant\Core\Contracts\ConversationStore;
use Subodh\SmartAiAssistant\Core\Contracts\UserContextResolver;
use Subodh\SmartAiAssistant\Core\Data\ConversationContext;
use Subodh\SmartAiAssistant\Core\Data\IncomingMessage;
use Subodh\SmartAiAssistant\Core\Data\Resolution;
use Subodh\SmartAiAssistant\Core\Data\StructuredProblem;
use Subodh\SmartAiAssistant\Core\Data\UserContext;
use Subodh\SmartAiAssistant\Support\Locales;

/**
 * Answers a button the user picked (a record, an FAQ entry), in the same
 * format as a message. Nothing is interpreted, and guards do not run: the same
 * pick may be repeated.
 */
class PickResponder
{
    /** Rules for what every pick sends along */
    public const RULES = [
        'conversation_id' => 'nullable|integer',
        'page_url'        => 'nullable|string|max:2048',
        'locale'          => 'nullable|string|max:20',
    ];

    public function __construct(
        private readonly UserContextResolver $users,
        private readonly ConversationStore $conversations,
        private readonly ResponseSerializer $serializer,
        private readonly Locales $locales,
    ) {
    }

    /**
     * @param  array<string, mixed>  $validated  Input checked with RULES
     * @param  Closure(UserContext): array{0: Resolution, 1: array<string, string>, 2: ?string}  $pick
     *         The reply, the button's text per language (stored as the user's message), and the category
     */
    public function respond(Request $request, array $validated, Closure $pick): array
    {
        $user = $this->users->resolve($request);
        $path = isset($validated['page_url']) ? (parse_url($validated['page_url'], PHP_URL_PATH) ?: null) : null;

        $conversationId = $this->conversations->open(
            isset($validated['conversation_id']) ? (int) $validated['conversation_id'] : null,
            $user,
            $request->hasSession() ? $request->session()->getId() : null,
            $path,
        );
        $state = $this->conversations->state($conversationId);
        $locale = $this->locales->choose($validated['locale'] ?? null, null, $state->get(MessageResponder::LOCALE_STATE_KEY), $user->locale);

        [$resolution, $label, $category] = $pick($user);

        $problem = new StructuredProblem(
            StructuredProblem::INTENT_REPORT_ERROR,
            $category !== null && $category !== '' ? [$category] : [],
            signals: ['input_type' => 'valid'],
        );

        if ($resolution->persist) {
            $message = new IncomingMessage($this->locales->pick($label, $locale)['text'] ?? '', IncomingMessage::SOURCE_PICKED, $path);
            $this->conversations->record($conversationId, new ConversationContext($user, $message, $state, $locale), $problem, $resolution);
        }

        return $this->serializer->toArray($resolution, $problem, $conversationId, $locale);
    }
}
