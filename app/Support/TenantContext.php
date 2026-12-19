<?php

namespace App\Support;

/**
 * Holds "which company is this request / job working for".
 *
 * Registered as a singleton in AppServiceProvider. HTTP middleware sets it from the
 * widget key or the logged-in user; queued jobs set it explicitly with run().
 */
class TenantContext
{
    private ?int $tenantId = null;

    public function set(int $tenantId): void
    {
        $this->tenantId = $tenantId;
    }

    public function id(): ?int
    {
        return $this->tenantId;
    }

    public function clear(): void
    {
        $this->tenantId = null;
    }

    /**
     * Run a callback as a given tenant, then restore the previous context.
     * Queue workers are long-running processes, so ALWAYS use this in jobs.
     */
    public function run(int $tenantId, callable $callback): mixed
    {
        $previous = $this->tenantId;
        $this->tenantId = $tenantId;

        try {
            return $callback();
        } finally {
            $this->tenantId = $previous;
        }
    }
}
