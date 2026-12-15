<?php

namespace LaraSlice\Slices\Audit;

/**
 * The wired security-event vocabulary of the Audit slice (B7).
 *
 * Names are `<slice>.<verb>` per the declaration. Existing
 * emitted names are aligned, never renamed: scope.context_rejected
 * (IdentifyTenant), access.platform_grant (Access), and the
 * party.* family stay exactly as they already ship.
 */
final class AuditEvents
{
    public const LOGIN = 'auth.login';

    public const LOGIN_FAILED = 'auth.login_failed';

    public const TOKEN_ISSUED = 'auth.token_issued';

    public const TOKEN_REVOKED = 'auth.token_revoked';

    public const PERMISSION_CHANGED = 'access.permission_changed';

    public const CONTEXT_REJECTED = 'scope.context_rejected';

    public const PLATFORM_GRANT = 'access.platform_grant';

    public const EXPORT_RUN = 'export.run';

    public const PRUNE = 'audit.prune';

    /** @return string[] every wired event name */
    public static function all(): array
    {
        return [
            self::LOGIN,
            self::LOGIN_FAILED,
            self::TOKEN_ISSUED,
            self::TOKEN_REVOKED,
            self::PERMISSION_CHANGED,
            self::CONTEXT_REJECTED,
            self::PLATFORM_GRANT,
            self::EXPORT_RUN,
            self::PRUNE,
        ];
    }
}
