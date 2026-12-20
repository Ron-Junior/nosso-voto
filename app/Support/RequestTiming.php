<?php

namespace App\Support;

class RequestTiming
{
    private ?float $requestStartedAt = null;

    private int $queryCount = 0;

    private float $queryTimeMs = 0.0;

    public function markStarted(float $timestamp): void
    {
        $this->requestStartedAt = $timestamp;
        $this->queryCount = 0;
        $this->queryTimeMs = 0.0;
    }

    public function startedAt(): ?float
    {
        return $this->requestStartedAt;
    }

    public function resetQueries(): void
    {
        $this->queryCount = 0;
        $this->queryTimeMs = 0.0;
    }

    public function reset(): void
    {
        $this->requestStartedAt = null;
        $this->queryCount = 0;
        $this->queryTimeMs = 0.0;
    }

    public function recordQuery(float $timeMs): void
    {
        $this->queryCount++;
        $this->queryTimeMs += $timeMs;
    }

    public function queryCount(): int
    {
        return $this->queryCount;
    }

    public function queryTimeMs(): float
    {
        return $this->queryTimeMs;
    }
}
