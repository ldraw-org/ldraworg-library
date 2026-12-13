<?php

namespace App\Services\External;

use Carbon\CarbonImmutable;

/**
 * A forum account as the Discourse API reports it. The id never changes; the username can.
 */
readonly class DiscourseUser
{
    public function __construct(
        public int $id,
        public string $username,
        public ?CarbonImmutable $lastSeenAt = null,
        public ?string $name = null,
    ) {
    }

    /**
     * @param array{id: int, username: string, last_seen_at?: ?string, name?: ?string} $data
     */
    public static function fromArray(array $data): self
    {
        return new self(
            (int) $data['id'],
            $data['username'],
            isset($data['last_seen_at']) ? CarbonImmutable::parse($data['last_seen_at']) : null,
            ($data['name'] ?? '') === '' ? null : $data['name'],
        );
    }
}
