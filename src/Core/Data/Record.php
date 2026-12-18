<?php

namespace Subodh\SmartAiAssistant\Core\Data;

use DateTimeInterface;

/**
 * One host record a user may ask about (a transfer, an application).
 */
final class Record
{
    /**
     * @param  string  $id  Host identifier, unique within its source; sent to the browser as a button value
     * @param  string  $status  As the host stores it; the playbook maps it to a reply
     * @param  DateTimeInterface  $createdAt  Decides "overdue" and the order of a list
     * @param  array<string, string|null>  $details  Display-safe values for reply texts, e.g.
     *         ['amount' => '₹500.00', 'bank_reference' => '...']; mask anything personal. Null values are unknown.
     */
    public function __construct(
        public readonly string $id,
        public readonly string $status,
        public readonly DateTimeInterface $createdAt,
        public readonly array $details = [],
    ) {
    }
}
