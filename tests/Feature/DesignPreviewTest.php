<?php

namespace Tests\Feature;

use Tests\TestCase;

class DesignPreviewTest extends TestCase
{
    public function test_the_component_preview_does_not_exist_outside_a_local_machine(): void
    {
        $this->get('/design-system')->assertNotFound();
        $this->assertFalse(app('router')->has('design.preview'));
    }
}
