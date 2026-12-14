<?php

namespace Tests\Feature;

use App\Services\ContractService;
use Tests\TestCase;

class ContractPdfResponseTest extends TestCase
{
    public function test_a_viewed_contract_is_returned_as_a_response_and_nothing_is_echoed(): void
    {
        $pdf = new \ReflectionMethod(ContractService::class, 'prepareDomPdf');

        $this->expectOutputString('');
        $response = $pdf->invoke(null, 436, '<p>Uji</p>', false, false, true);
        $this->assertSame('application/pdf', $response->headers->get('Content-Type'));
        $this->assertSame('inline; filename="436.pdf"', $response->headers->get('Content-Disposition'));
        $this->assertStringStartsWith('%PDF', $response->getContent());
        $this->assertStringStartsWith('%PDF', $pdf->invoke(null, 436, '<p>Uji</p>', false, false, false));
    }
}
