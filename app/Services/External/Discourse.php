<?php

namespace App\Services\External;

use Carbon\CarbonInterface;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Client for the LDraw.org Discourse forum's API. Forum and Library accounts stay separate; this only
 * reads forum accounts and manages forum group membership. Call it from queued jobs or commands, never
 * while rendering a page.
 *
 * Only production writes to the forum; elsewhere writes are logged and skipped, while reads still go through.
 */
class Discourse
{
    protected const int MAX_ATTEMPTS = 3;
    protected const int CONNECT_TIMEOUT_SECONDS = 10;
    protected const int REQUEST_TIMEOUT_SECONDS = 30;

    /** Longest wait honoured from a 429 Retry-After header before retrying. */
    protected const int MAX_RETRY_WAIT_SECONDS = 60;

    /** Users per page of the admin user list (fixed by Discourse). */
    protected const int USER_LIST_PAGE_SIZE = 100;

    /** Most results Discourse returns from one user search. */
    protected const int USER_SEARCH_LIMIT = 50;

    /** Discourse's maximum for both listing group members and adding them in one call. */
    protected const int GROUP_BATCH_SIZE = 1000;

    protected string $url;
    protected string $apiKey;
    protected string $apiUsername;
    protected string $internalIp;

    public function __construct()
    {
        $this->url = rtrim((string) config('ldraw.discourse.url'), '/');
        $this->apiKey = (string) config('ldraw.discourse.api_key');
        $this->apiUsername = (string) config('ldraw.discourse.api_username');
        $this->internalIp = (string) config('ldraw.discourse.internal_ip');
    }

    public function isConfigured(): bool
    {
        return $this->url !== '' && $this->apiKey !== '' && $this->apiUsername !== '';
    }

    /**
     * The forum account with this username, or null if there is none.
     *
     * @throws DiscourseRequestFailed
     */
    public function findUser(string $username): ?DiscourseUser
    {
        $response = $this->send('get', '/u/' . rawurlencode($username) . '.json', allowedStatuses: [404]);

        return $response->notFound() ? null : DiscourseUser::fromArray($response->json('user'));
    }

    /**
     * The forum account with this id, or null if there is none.
     *
     * @throws DiscourseRequestFailed
     */
    public function getUser(int $id): ?DiscourseUser
    {
        $response = $this->send('get', "/admin/users/{$id}.json", allowedStatuses: [404]);

        return $response->notFound() ? null : DiscourseUser::fromArray($response->json());
    }

    /**
     * Forum accounts whose username or name matches the search term, best matches first.
     *
     * @return Collection<int, DiscourseUser>
     * @throws DiscourseRequestFailed
     */
    public function searchUsers(string $term, int $limit = 20): Collection
    {
        $users = $this->send('get', '/u/search/users.json', [
            'term' => $term,
            'limit' => min($limit, self::USER_SEARCH_LIMIT),
        ])->json('users') ?? [];

        return collect($users)->map(DiscourseUser::fromArray(...));
    }

    /**
     * The primary email address of the forum account. Discourse records each lookup in its staff action log.
     *
     * @throws DiscourseRequestFailed
     */
    public function userEmail(string $username): ?string
    {
        $response = $this->send('get', '/u/' . rawurlencode($username) . '/emails.json', allowedStatuses: [404]);

        return $response->notFound() ? null : $response->json('email');
    }

    /**
     * Active forum accounts seen at or after $since, most recently seen first.
     *
     * @return Collection<int, DiscourseUser>
     * @throws DiscourseRequestFailed
     */
    public function usersSeenSince(CarbonInterface $since): Collection
    {
        $users = collect();

        for ($page = 1; ; $page++) {
            $rows = $this->send('get', '/admin/users/list/active.json', ['order' => 'seen', 'page' => $page])->json();

            foreach ($rows as $row) {
                $user = DiscourseUser::fromArray($row);
                if (is_null($user->lastSeenAt) || $user->lastSeenAt->lt($since)) {
                    return $users;
                }
                $users->push($user);
            }

            if (count($rows) < self::USER_LIST_PAGE_SIZE) {
                return $users;
            }
        }
    }

    /**
     * The id of the group with this name, or null if there is none.
     *
     * @throws DiscourseRequestFailed
     */
    public function groupId(string $name): ?int
    {
        $response = $this->send('get', '/groups/' . rawurlencode($name) . '.json', allowedStatuses: [404]);

        return $response->notFound() ? null : (int) $response->json('group.id');
    }

    /**
     * Every member of the group with this name (owners included).
     *
     * @return Collection<int, DiscourseUser>
     * @throws DiscourseRequestFailed if the group does not exist or a page fails
     */
    public function groupMembers(string $name): Collection
    {
        $members = collect();
        $offset = 0;

        do {
            $response = $this->send('get', '/groups/' . rawurlencode($name) . '/members.json', [
                'limit' => self::GROUP_BATCH_SIZE,
                'offset' => $offset,
            ]);

            $page = $response->json('members');
            $members->push(...array_map(DiscourseUser::fromArray(...), $page));
            $offset += self::GROUP_BATCH_SIZE;
        } while (count($page) === self::GROUP_BATCH_SIZE);

        return $members;
    }

    /**
     * Adds the forum users to the group. Users already in it are skipped.
     *
     * @param array<int, int> $userIds
     * @throws DiscourseRequestFailed
     */
    public function addGroupMembers(int $groupId, array $userIds): void
    {
        if (!$this->writesAllowed("add users to group {$groupId}", $userIds)) {
            return;
        }

        foreach (array_chunk(array_values(array_unique($userIds)), self::GROUP_BATCH_SIZE) as $chunk) {
            // Discourse answers 422 when every user given is already a member
            $this->send('put', "/admin/groups/{$groupId}/members.json", ['user_ids' => implode(',', $chunk)], allowedStatuses: [422]);
        }
    }

    /**
     * Removes the forum users from the group. Users not in it are skipped.
     *
     * @param array<int, int> $userIds
     * @throws DiscourseRequestFailed
     */
    public function removeGroupMembers(int $groupId, array $userIds): void
    {
        if (!$this->writesAllowed("remove users from group {$groupId}", $userIds)) {
            return;
        }

        foreach (array_chunk(array_values(array_unique($userIds)), self::GROUP_BATCH_SIZE) as $chunk) {
            $this->send('delete', "/admin/groups/{$groupId}/members.json", ['user_ids' => implode(',', $chunk)]);
        }
    }

    /**
     * Link that opens the forum's composer with a private message to the user. Makes no API call.
     */
    public function newMessageUrl(string $username, string $title = '', string $body = ''): string
    {
        return "{$this->url}/new-message?" . http_build_query(array_filter([
            'username' => $username,
            'title' => $title,
            'body' => $body,
        ], fn (string $value): bool => $value !== ''), '', '&', PHP_QUERY_RFC3986);
    }

    /**
     * Sends a request, retrying connection errors, 429s (after Retry-After) and 5xx responses.
     *
     * @param 'get'|'put'|'delete' $method
     * @param array<string, int|string> $data
     * @param array<int, int> $allowedStatuses failure statuses returned to the caller instead of thrown
     * @throws DiscourseRequestFailed if the API is not configured, the forum cannot be reached,
     *     or the response failed with a status not in $allowedStatuses
     */
    protected function send(string $method, string $path, array $data = [], array $allowedStatuses = []): Response
    {
        if (!$this->isConfigured()) {
            throw new DiscourseRequestFailed('The Discourse API is not configured');
        }

        try {
            $response = $this->client()->{$method}($path, $data);
        } catch (ConnectionException $e) {
            throw new DiscourseRequestFailed("Could not reach the forum for {$path}: {$e->getMessage()}", previous: $e);
        }

        if ($response->failed() && !in_array($response->status(), $allowedStatuses, true)) {
            throw new DiscourseRequestFailed(
                "Discourse request {$method} {$path} failed: HTTP {$response->status()} " . mb_substr($response->body(), 0, 500)
            );
        }

        return $response;
    }

    /**
     * Only production changes the forum, so development and test sites can read live forum data safely.
     *
     * @param array<int, int> $userIds
     */
    protected function writesAllowed(string $action, array $userIds): bool
    {
        if (app()->isProduction()) {
            return true;
        }

        Log::info("Skipped Discourse write outside production: {$action}", ['user_ids' => $userIds]);

        return false;
    }

    protected function client(): PendingRequest
    {
        return Http::baseUrl($this->url)
            ->withOptions($this->connectionOptions())
            ->withHeaders([
                'Api-Key' => $this->apiKey,
                'Api-Username' => $this->apiUsername,
            ])
            ->acceptJson()
            ->connectTimeout(self::CONNECT_TIMEOUT_SECONDS)
            ->timeout(self::REQUEST_TIMEOUT_SECONDS)
            ->retry(
                self::MAX_ATTEMPTS,
                fn (int $attempt, Throwable $e): int => $this->retryDelayMilliseconds($attempt, $e),
                fn (Throwable $e): bool => $e instanceof ConnectionException
                    || ($e instanceof RequestException && ($e->response->status() === 429 || $e->response->serverError())),
                throw: false,
            );
    }

    /**
     * With an internal IP set, connect to the forum over the internal network while keeping the public
     * hostname for the Host header and the TLS certificate check.
     *
     * @return array{curl?: array<int, array<int, string>>}
     */
    protected function connectionOptions(): array
    {
        if ($this->internalIp === '') {
            return [];
        }

        $scheme = parse_url($this->url, PHP_URL_SCHEME);
        $host = parse_url($this->url, PHP_URL_HOST);
        $port = parse_url($this->url, PHP_URL_PORT) ?? ($scheme === 'http' ? 80 : 443);

        return ['curl' => [CURLOPT_RESOLVE => ["{$host}:{$port}:{$this->internalIp}"]]];
    }

    protected function retryDelayMilliseconds(int $attempt, Throwable $e): int
    {
        if ($e instanceof RequestException && $e->response->status() === 429) {
            $wait = (int) $e->response->header('Retry-After');
            return min(max($wait, 1), self::MAX_RETRY_WAIT_SECONDS) * 1000;
        }

        return $attempt * 1000;
    }
}
