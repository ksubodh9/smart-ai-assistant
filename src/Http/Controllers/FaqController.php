<?php

namespace Subodh\SmartAiAssistant\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Subodh\SmartAiAssistant\Core\Data\Resolution;
use Subodh\SmartAiAssistant\Faq\FaqRepository;
use Subodh\SmartAiAssistant\Faq\FaqResponder;
use Subodh\SmartAiAssistant\Http\PickResponder;
use Subodh\SmartAiAssistant\Support\ResponseCatalog;

/**
 * POST /smart-assistant/faq: the user picked a "did you mean ...?" entry.
 */
class FaqController extends Controller
{
    public function show(Request $request, PickResponder $picks, FaqRepository $faq, FaqResponder $responder, ResponseCatalog $responses)
    {
        $validated = $request->validate(['entry' => 'required|integer'] + PickResponder::RULES);

        return response()->json($picks->respond($request, $validated, function () use ($validated, $faq, $responder, $responses) {
            $entry = config('smart-ai-assistant.capabilities.faq_search')
                ? ($faq->find(config('smart-ai-assistant.default_service', 'general'), [(int) $validated['entry']])[0] ?? null)
                : null;
            $reply = $entry !== null ? $responder->answer($entry, matched: false) : null;

            return $reply !== null
                ? [$reply, $responder->label($entry), null]
                : [new Resolution(Resolution::UNRESOLVED, 'unknown', $responses->answers('unknown')), [], null];
        }));
    }
}
