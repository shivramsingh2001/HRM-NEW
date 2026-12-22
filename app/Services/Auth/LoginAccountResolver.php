<?php

namespace App\Services\Auth;

use App\Models\User;
use Illuminate\Support\Facades\Hash;

/**
 * Finds the account a login belongs to before any company is known (web login and the
 * mobile /api/login company lookup). Employee IDs are unique per company only (companies
 * may type their own), so one ID can exist in several companies:
 *  - one account with that ID → that account (the caller checks the password as before);
 *  - several → the one whose password matches; if none matches, the first account (so the
 *    caller answers "wrong password" exactly as for a single account and nothing reveals that
 *    the ID exists elsewhere); if the password matches in more than one company → ambiguous,
 *    the person has to log in with email / mobile, which are unique everywhere.
 */
class LoginAccountResolver
{
    /** More accounts than this with one ID is not a real case; caps the password checks. */
    private const MAX_MATCHES = 10;

    public const AMBIGUOUS_MESSAGE = 'This employee ID and password are used in more than one company. Please log in with your email or mobile number.';

    /**
     * @return array{user:?User, ambiguous:bool}
     */
    public static function resolve(string $column, string $value, string $password): array
    {
        // pre-auth: no company yet — every row carries its own tenant_id, which the caller uses
        $matches = User::withoutGlobalScope('tenant')
            ->where($column, $value)
            ->orderBy('id')
            ->limit(self::MAX_MATCHES)
            ->get();

        if ($matches->count() <= 1) {
            return ['user' => $matches->first(), 'ambiguous' => false];
        }

        $right = $matches->filter(fn (User $u) => $password !== '' && Hash::check($password, (string) $u->password))->values();

        return match (true) {
            $right->count() === 1 => ['user' => $right->first(), 'ambiguous' => false],
            $right->count() > 1 => ['user' => null, 'ambiguous' => true],
            default => ['user' => $matches->first(), 'ambiguous' => false],
        };
    }
}
