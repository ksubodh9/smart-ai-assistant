<?php

namespace Subodh\SmartAiAssistant\Console\Commands;

use Illuminate\Console\Command;
use RuntimeException;
use Subodh\SmartAiAssistant\Faq\FaqRepository;
use Subodh\SmartAiAssistant\Faq\RetrievalClient;

class Reindex extends Command
{
    protected $signature = 'smart-ai:reindex';

    protected $description = 'Send all FAQ entries to the retrieval service, replacing its index';

    public function handle(FaqRepository $faq, RetrievalClient $client)
    {
        $entries = $faq->indexEntries();

        if ($entries === []) {
            $this->error('There are no FAQ entries; import them with smart-ai:import-faq.');

            return 1;
        }

        try {
            $client->replaceFaq($entries);
            $info = $client->info();
        } catch (RuntimeException $e) {
            $this->error($e->getMessage());

            return 1;
        }

        $this->info(sprintf('Indexed %d entries with %d phrasings.', count($entries), array_sum(array_map(fn ($e) => count($e['variants']), $entries))));

        // Without calibration the service's limits are placeholders: wrong answers would look confident
        if (($info['thresholds']['calibrated'] ?? false) !== true) {
            $this->warn('The service has no calibrated thresholds. Do not turn on faq_search for users yet: run its evaluation with --write-thresholds and set THRESHOLDS_FILE.');
        }

        return 0;
    }
}
