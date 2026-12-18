<?php

namespace Subodh\SmartAiAssistant\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Subodh\SmartAiAssistant\Core\Contracts\UserContextResolver;
use Subodh\SmartAiAssistant\Core\Data\Resolution;
use Subodh\SmartAiAssistant\Core\Data\UserContext;
use Subodh\SmartAiAssistant\Http\PickResponder;
use Subodh\SmartAiAssistant\Http\ResponseSerializer;
use Subodh\SmartAiAssistant\Playbooks\PlaybookRegistry;
use Subodh\SmartAiAssistant\Playbooks\PlaybookResponder;
use Subodh\SmartAiAssistant\Support\Locales;
use Subodh\SmartAiAssistant\Support\ResponseCatalog;
use Throwable;

/**
 * The user's own records, for playbooks.
 */
class RecordController extends Controller
{
    /**
     * GET /smart-assistant/open-items: records still waiting for something,
     * offered when the widget opens. Never stores anything.
     * {protocol, title, actions[]}; actions is empty when there is nothing to offer.
     */
    public function index(
        Request $request,
        UserContextResolver $users,
        PlaybookRegistry $playbooks,
        PlaybookResponder $responder,
        ResponseSerializer $serializer,
        ResponseCatalog $responses,
        Locales $locales,
    ) {
        $request->validate(['locale' => ['nullable', 'string', 'max:20']]);

        $user = $users->resolve($request);
        $locale = $locales->choose($request->query('locale'), null, null, $user->locale);
        $max = max(0, (int) config('smart-ai-assistant.open_items.max_shown', 3));
        $items = [];

        if ($user->isAuthenticated()) {
            foreach ($playbooks->all() as $playbook) {
                try {
                    foreach ($responder->records($playbook, $user, $max, openOnly: true) as $record) {
                        $items[] = ['at' => $record->createdAt, 'action' => $responder->recordAction($playbook, $record)];
                    }
                } catch (Throwable $e) {
                    report($e); // the widget opens without this playbook's records
                }
            }
        }

        usort($items, fn ($a, $b) => $b['at'] <=> $a['at']);
        $actions = array_column(array_slice($items, 0, $max), 'action');

        if ($actions !== []) {
            $actions[] = $responder->otherAction();
        }

        return response()->json([
            'protocol' => ResponseSerializer::PROTOCOL,
            'title'    => $actions === [] ? null : ($locales->pick($responses->answers('open_items'), $locale)['text'] ?? ''),
            'actions'  => $serializer->actionList($actions, $locale),
        ]);
    }

    /**
     * POST /smart-assistant/record: the user picked a record. The reply has the
     * same format as /message. "Not yours" and "does not exist" look the same.
     */
    public function show(Request $request, PickResponder $picks, PlaybookRegistry $playbooks, PlaybookResponder $responder, ResponseCatalog $responses)
    {
        $validated = $request->validate([
            'playbook' => 'required|string|max:64',
            'record'   => 'required|string|max:100',
        ] + PickResponder::RULES);

        return response()->json($picks->respond($request, $validated, function (UserContext $user) use ($validated, $playbooks, $responder, $responses) {
            $playbook = null;
            $problem = 'tool_not_found';

            try {
                $playbook = $playbooks->get($validated['playbook']);
                $record = $playbook !== null && $user->isAuthenticated() ? $playbook->source->find($user, $validated['record']) : null;

                if ($record !== null) {
                    return [$responder->reply($playbook, $record), $responder->recordAction($playbook, $record)['label'], $playbook->category()];
                }
            } catch (Throwable $e) {
                report($e);
                $problem = 'tool_failed';
            }

            return [
                new Resolution(Resolution::UNRESOLVED, 'playbook', $responses->answers($problem), provenance: ['strategy' => 'playbook']),
                [],
                $playbook?->category(),
            ];
        }));
    }
}
