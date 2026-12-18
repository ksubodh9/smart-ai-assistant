<?php

namespace Subodh\SmartAiAssistant\Core\Contracts;

use Subodh\SmartAiAssistant\Core\Data\Record;
use Subodh\SmartAiAssistant\Core\Data\UserContext;

/**
 * Read access to the records one playbook is about. Hosts implement it; the
 * package never reads host tables.
 *
 * Both methods must only return records this user may see. Record ids come
 * back from the browser, so find() has to check ownership itself.
 */
interface RecordSource
{
    /**
     * The user's recent records, newest first.
     *
     * @return list<Record>
     */
    public function recent(UserContext $user, int $limit): array;

    /**
     * Null both for "not yours" and "does not exist".
     */
    public function find(UserContext $user, string $id): ?Record;
}
