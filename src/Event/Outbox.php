<?php

declare(strict_types=1);

namespace SiloKit\Contracts\Event;

/**
 * Transactional outbox (spec 7.1): add() joins the caller's open business transaction, so the
 * business change and its event commit or roll back together. Publishing happens later.
 */
interface Outbox
{
    public function add(EventEnvelope $event): void;
}
