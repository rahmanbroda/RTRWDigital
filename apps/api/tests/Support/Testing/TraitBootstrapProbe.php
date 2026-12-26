<?php

namespace Tests\Support\Testing;

/**
 * Trait penanda (khusus test) untuk membuktikan bahwa bootstrap trait
 * (`parent::setUpTraits()` → mis. RefreshDatabase) TIDAK dijalankan ketika
 * preflight keselamatan database gagal.
 */
trait TraitBootstrapProbe
{
    public static bool $bootstrapped = false;

    protected function setUpTraitBootstrapProbe(): void
    {
        static::$bootstrapped = true;
    }
}
