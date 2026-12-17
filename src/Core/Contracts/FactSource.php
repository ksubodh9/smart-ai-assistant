<?php

namespace Subodh\SmartAiAssistant\Core\Contracts;

/**
 * Current values of the facts that answers refer to as {{key}}.
 */
interface FactSource
{
    /**
     * @param  list<string>  $keys
     * @return array<string, array<string, string>> Key => text per language code; keys without a current value are left out
     */
    public function current(array $keys): array;
}
