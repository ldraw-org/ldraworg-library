<?php

namespace App\Services\User;

use App\Models\User;
use App\Services\External\Discourse;
use App\Services\External\DiscourseRequestFailed;
use App\Services\External\DiscourseUser;
use Illuminate\Support\Str;

/**
 * Finds the forum account that belongs to a library user, through the same rules the MyBB to Discourse import
 * used: the forum username comes from the MyBB login name (the user's name) and the forum display name from the
 * MyBB username (the user's real name).
 *
 * An account is accepted on its MyBB uid when the forum makes import_id public (public_user_custom_fields) and
 * the user has one; otherwise its display name must equal the user's real name.
 */
class ForumAccountMatcher
{
    /** Display-name search results checked before giving up. */
    protected const int SEARCH_LIMIT = 10;

    /** The forum's min_username_length and max_username_length settings. */
    protected const int MIN_USERNAME_LENGTH = 3;
    protected const int MAX_USERNAME_LENGTH = 20;

    public function __construct(
        protected Discourse $discourse
    ) {
    }

    /**
     * @return array{0: ?DiscourseUser, 1: string} the account, or null, and how it was found or why none was
     * @throws DiscourseRequestFailed
     */
    public function match(User $user): array
    {
        $byUsername = $this->discourse->findUser($this->forumUsername($user->name));
        if (!is_null($byUsername) && $this->belongsTo($byUsername, $user)) {
            return [$byUsername, 'username'];
        }

        if (trim((string) $user->realname) === '') {
            return [null, is_null($byUsername) ? 'no forum account found' : 'forum account found but its MyBB uid differs'];
        }

        $sameName = $this->discourse->searchUsers($user->realname, self::SEARCH_LIMIT)
            ->filter(fn (DiscourseUser $account): bool => $account->name === $user->realname)
            ->reject(fn (DiscourseUser $account): bool => $account->id === $byUsername?->id);
        if ($sameName->count() > 1) {
            return [null, 'several forum accounts have this name'];
        }
        if ($sameName->isNotEmpty()) {
            // Search results leave out custom fields, so look the account up for its MyBB uid
            $account = $this->discourse->findUser($sameName->first()->username);
            if (!is_null($account) && $this->belongsTo($account, $user)) {
                return [$account, 'name'];
            }
        }

        return [null, is_null($byUsername) ? 'no forum account found' : 'forum account found but its name or MyBB uid differs'];
    }

    protected function belongsTo(DiscourseUser $account, User $user): bool
    {
        if (!is_null($account->importId) && !is_null($user->mybb_user_id)) {
            return $account->importId === (string) $user->mybb_user_id;
        }

        return $account->name === $user->realname;
    }

    /**
     * The forum username the import made from a MyBB login name: an email address keeps only its local part, then
     * Discourse's own rules for ASCII usernames apply (UserNameSuggester::fix_username).
     */
    protected function forumUsername(string $name): string
    {
        $name = trim($name);
        if (preg_match('/\A[^@\s]+@[^@\s]+\.[^@\s]+\z/', $name) === 1) {
            $name = explode('@', $name)[0];
        }

        $name = Str::ascii($name);
        $name = preg_replace('/[^\w.-]/', '_', $name);
        $name = preg_replace('/\A[^a-zA-Z0-9_]+/', '', $name);
        $name = preg_replace('/\.(js|json|css|htm|html|xml|jpg|jpeg|png|gif|bmp|ico|tif|tiff|woff)\z/i', '_', $name);
        $name = preg_replace('/[^a-zA-Z0-9]+\z/', '', $name);
        $name = preg_replace('/[-_.]{2,}/', '_', $name);

        $name = preg_replace('/[^a-zA-Z0-9]+\z/', '', substr($name, 0, self::MAX_USERNAME_LENGTH));

        return str_pad($name, self::MIN_USERNAME_LENGTH, '1');
    }
}
