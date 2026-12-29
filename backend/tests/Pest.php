<?php

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

require_once __DIR__.'/Support/helpers.php';

pest()->extend(TestCase::class)
    ->use(RefreshDatabase::class)
    ->beforeEach(function (): void {
        // Behave like a request coming from our own website.
        $this->withHeaders(['Origin' => 'http://localhost:3000', 'Accept-Language' => 'en']);
    })
    ->in('Feature');
