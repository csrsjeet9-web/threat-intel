<?php

declare(strict_types=1);

namespace App\Authorization;

use Illuminate\Auth\Access\Response;

/**
 * The result of one access decision: allowed or not, why, and which ACL
 * entries / policies decided it (ids like "acl:42" or "policy:owner-full-access@v3").
 */
final readonly class Decision
{
    public const string UNAUTHENTICATED = 'unauthenticated';

    public const string TENANT_MISMATCH = 'tenant_mismatch';

    public const string ACL_DENY = 'acl_deny';

    public const string POLICY_ERROR = 'policy_error';

    public const string POLICY_DENY = 'policy_deny';

    public const string ACL_ALLOW = 'acl_allow';

    public const string POLICY_ALLOW = 'policy_allow';

    public const string DEFAULT_DENY = 'default_deny';

    /**
     * @param  list<string>  $matched
     */
    private function __construct(
        public bool $allowed,
        public string $reason,
        public array $matched = [],
    ) {}

    /**
     * @param  list<string>  $matched
     */
    public static function allow(string $reason, array $matched = []): self
    {
        return new self(true, $reason, $matched);
    }

    /**
     * @param  list<string>  $matched
     */
    public static function deny(string $reason, array $matched = []): self
    {
        return new self(false, $reason, $matched);
    }

    public function denied(): bool
    {
        return ! $this->allowed;
    }

    /**
     * Gate response. Denials can be rendered as 404 so that a probing user cannot
     * tell "exists but not yours" from "does not exist" (IDOR enumeration).
     */
    public function toGateResponse(bool $denyAsNotFound): Response
    {
        if ($this->allowed) {
            return Response::allow();
        }

        return $denyAsNotFound ? Response::denyAsNotFound() : Response::deny();
    }

    /**
     * @return array{allowed: bool, reason: string, matched: list<string>}
     */
    public function toArray(): array
    {
        return ['allowed' => $this->allowed, 'reason' => $this->reason, 'matched' => $this->matched];
    }
}
