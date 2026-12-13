<?php

namespace Tests\Feature;

use Tests\TestCase;

class NoIndexTest extends TestCase
{
    public function test_only_the_real_domain_may_be_indexed(): void
    {
        $this->get('https://newcp.soundfresh.id/robots.txt')->assertOk()->assertHeader('X-Robots-Tag', 'noindex, nofollow');
        $this->get('https://soundfresh.id/robots.txt')->assertOk()->assertHeaderMissing('X-Robots-Tag');
        $this->get('https://www.soundfresh.id/robots.txt')->assertOk()->assertHeaderMissing('X-Robots-Tag');
    }
}
