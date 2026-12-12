<?php

namespace App\Services;

use App\Models\Member;
use App\Models\User;

/**
 * The member profile is the one place a person's name is kept: their
 * login (users table) follows it. Runs whenever a member is saved, and
 * from `php artisan members:sync-user-names` for existing data.
 */
class MemberUserSync
{
    /** @return array<string, array{0: mixed, 1: mixed}> what changed on the login: field => [old, new] */
    public function sync(Member $member, bool $save = true): array
    {
        if (!$member->user_id || !($user = User::find($member->user_id))) {
            return [];
        }

        $wanted = [
            'first_name' => trim((string) $member->first_name),
            'last_name' => trim((string) $member->last_name) !== '' ? trim((string) $member->last_name) : $user->last_name,
        ];

        // Email too, when the member has one and no other login uses it.
        $email = mb_strtolower(trim((string) $member->email));
        if ($email !== '' && $email !== mb_strtolower((string) $user->email)
            && !User::whereRaw('LOWER(email) = ?', [$email])->whereKeyNot($user->id)->exists()) {
            $wanted['email'] = $email;
        }

        $changes = [];
        foreach ($wanted as $field => $value) {
            if ($value !== '' && $value !== null && (string) $user->{$field} !== (string) $value) {
                $changes[$field] = [$user->{$field}, $value];
                $user->{$field} = $value;
            }
        }

        if ($changes && $save) {
            $user->save();
        }

        return $changes;
    }
}
