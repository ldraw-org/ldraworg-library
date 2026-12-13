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
        public bool $isGroupOwner = false,
        public ?string $importId = null,
    ) {
    }

    /**
     * @param array{id: int, username: string, last_seen_at?: ?string, name?: ?string, custom_fields?: array<string, mixed>} $data
     * @param bool $isGroupOwner whether the account owns the group it was listed from
     *
     * importId is the account's MyBB uid, present only when the forum lists import_id in its
     * public_user_custom_fields setting.
     */
    public static function fromArray(array $data, bool $isGroupOwner = false): self
    {
        return new self(
            (int) $data['id'],
            $data['username'],
            isset($data['last_seen_at']) ? CarbonImmutable::parse($data['last_seen_at']) : null,
            ($data['name'] ?? '') === '' ? null : $data['name'],
            $isGroupOwner,
            isset($data['custom_fields']['import_id']) ? (string) $data['custom_fields']['import_id'] : null,
        );
    }
}
