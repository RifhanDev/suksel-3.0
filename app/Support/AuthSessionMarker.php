<?php

namespace App\Support;

use Illuminate\Http\Request;

/**
 * Long-lived cookie that marks a browser as having had an authenticated
 * session. When Laravel's idle session expires, the auth session is gone but
 * this cookie remains — so we can show "sesi telah tamat" instead of a bare
 * login redirect. Cleared on intentional logout.
 */
class AuthSessionMarker
{
	public const COOKIE = 'stos_was_authenticated';

	public static function mark(): void
	{
		$minutes = max((int) config('session.lifetime', 30) * 2, 120);

		cookie()->queue(cookie(
			self::COOKIE,
			'1',
			$minutes,
			null,
			null,
			null,
			true,
			false,
			'Lax'
		));
	}

	public static function clear(): void
	{
		cookie()->queue(cookie()->forget(self::COOKIE));
	}

	public static function present(Request $request): bool
	{
		return (string) $request->cookies->get(self::COOKIE) === '1';
	}
}
