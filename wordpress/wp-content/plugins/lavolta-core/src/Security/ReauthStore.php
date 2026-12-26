<?php

declare(strict_types=1);

namespace LaVolta\Security;

/** Where the "password confirmed at …" of the CURRENT session is kept. Another session never sees it. */
interface ReauthStore
{
    /** True when there is a session that can hold a confirmation. */
    public function hasSession(): bool;

    public function confirmedAt(): ?int;

    public function remember(int $at): void;

    public function forget(): void;
}
